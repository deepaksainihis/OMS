<?php

namespace App\Services\Orders;

use App\Enums\InventoryTransactionType;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentRecordType;
use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\InventoryService;
use App\Services\NumberSequenceService;
use App\Services\Pricing\OrderQuote;
use App\Services\Pricing\PricingContext;
use App\Services\Pricing\PricingService;
use App\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Order confirmation (spec §9) — one DB transaction:
 *  1. lock the products (SELECT … FOR UPDATE, ordered by id → no deadlocks)
 *  2. validate products / customer / stock (aggregated per product)
 *  3. price on the server (PricingService) — client totals are ignored
 *  4. save order + item snapshots, 5. ledger "sale" rows + stock update,
 *  6. optional payments. Any failure rolls everything back.
 * Concurrent sales of the same product serialise on the product row lock,
 * so stock can never be oversold.
 */
class OrderService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly InventoryService $inventory,
        private readonly NumberSequenceService $numbers,
        private readonly PaymentService $payments,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Price a cart without saving (APK cart / order summary screen).
     *
     * @param  array{customer_id?: ?int, items: array, order_discount_type?: ?string, order_discount_value?: mixed}  $input
     */
    public function quote(array $input, User $by): OrderQuote
    {
        $customer = $this->customer($input['customer_id'] ?? null);
        $products = $this->products($input['items'] ?? [], lock: false);
        $this->assertDiscountAllowed($input, $by);

        return $this->pricing->quote($this->lines($input['items'], $products), PricingContext::forTenant(TenantContext::tenant(), $customer),
            $input['order_discount_type'] ?? null, $input['order_discount_value'] ?? null);
    }

    /**
     * @param  array{customer_id?: ?int, items: array<int, array{product_id: int, quantity: mixed, discount_type?: ?string, discount_value?: mixed}>, order_discount_type?: ?string, order_discount_value?: mixed, notes?: ?string, guest_name?: ?string, payments?: array}  $input
     */
    public function place(array $input, User $by, ?string $idempotencyKey = null): Order
    {
        $tenant = TenantContext::tenant() ?? throw new DomainException('No business context.', 'NO_TENANT', 403);

        if ($idempotencyKey !== null && ($existing = Order::query()->where('idempotency_key', $idempotencyKey)->first())) {
            return $existing->load('items'); // safe retry after a network failure
        }

        if (! $by->can('orders.create')) {
            throw DomainException::notAllowed('You are not allowed to create orders.');
        }

        $this->assertDiscountAllowed($input, $by);

        if (! empty($input['payments']) && ! $by->can('payments.create')) {
            throw DomainException::notAllowed('You are not allowed to take payments.', 'PAYMENT_NOT_ALLOWED');
        }

        if ($by->is_guest && blank($input['guest_name'] ?? null)) {
            throw new DomainException('Enter your name before placing the order.', 'GUEST_NAME_REQUIRED');
        }

        $order = DB::transaction(function () use ($input, $by, $tenant, $idempotencyKey): Order {
            $customer = $this->customer($input['customer_id'] ?? null);
            $products = $this->products($input['items'] ?? [], lock: true);
            $this->assertStock($input['items'], $products);

            $quote = $this->pricing->quote($this->lines($input['items'], $products), PricingContext::forTenant($tenant, $customer),
                $input['order_discount_type'] ?? null, $input['order_discount_value'] ?? null);

            $order = (new Order)->forceFill([
                'order_number' => $this->numbers->next(NumberSequenceService::ORDER),
                'customer_id' => $customer->id,
                'customer_snapshot' => $customer->snapshot(),
                'currency_code' => $quote->currencyCode,
                'tax_mode' => $tenant->tax_mode,
                'prices_include_tax' => PricingContext::forTenant($tenant)->pricesIncludeTax,
                'is_inter_state' => $quote->interState,
                'subtotal' => $quote->subtotal,
                'discount_type' => $quote->discountType,
                'discount_value' => $quote->discountValue,
                'discount_amount' => $quote->discountAmount,
                'taxable_total' => $quote->taxableTotal,
                'tax_amount' => $quote->taxAmount,
                'cgst_total' => $quote->cgstTotal,
                'sgst_total' => $quote->sgstTotal,
                'igst_total' => $quote->igstTotal,
                'round_off' => $quote->roundOff,
                'total_amount' => $quote->totalAmount,
                'paid_total' => '0',
                'refunded_total' => '0',
                'returned_total' => '0',
                'payment_status' => OrderPaymentStatus::Unpaid,
                'order_status' => OrderStatus::Confirmed,
                'guest_name' => $by->is_guest ? trim((string) $input['guest_name']) : null,
                'notes' => $input['notes'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'created_by' => $by->id,
            ]);
            $order->save();

            foreach ($quote->lines as $line) {
                $item = (new OrderItem)->forceFill(['order_id' => $order->id] + $line);
                $item->save();

                $this->inventory->record($products[$line['product_id']], InventoryTransactionType::Sale,
                    BigDecimal::of($line['quantity'])->negated(), $order, "Order {$order->order_number}", $by);
            }

            foreach ($input['payments'] ?? [] as $payment) {
                $this->payments->record($order, $payment, $by);
            }

            // Invoice number + business/customer snapshot are fixed at the moment of sale.
            $invoices = app(InvoiceService::class);
            if ($invoices->featureEnabled()) {
                $invoices->issue($order);
            }

            return $order;
        });

        $this->logger->log('order.created', $order, ['total' => $order->total_amount], actor: $by);

        return $order->refresh()->load('items');
    }

    /**
     * Cancel an order with no returns: restores all stock through the ledger
     * and refunds whatever was paid (method given by the user).
     *
     * @param  array{method?: string, channel?: ?string, reference?: ?string, cheque_bank?: ?string, cheque_date?: ?string}  $refund
     */
    public function cancel(Order $order, User $by, string $reason, array $refund = ['method' => 'cash']): Order
    {
        if (! $by->can('orders.cancel')) {
            throw DomainException::notAllowed('You are not allowed to cancel orders.');
        }

        $order = DB::transaction(function () use ($order, $by, $reason, $refund): Order {
            /** @var Order $locked */
            $locked = Order::query()->with('items')->lockForUpdate()->findOrFail($order->id);

            if ($locked->order_status !== OrderStatus::Confirmed) {
                throw new DomainException('Only confirmed orders without returns can be cancelled. Use a return instead.', 'INVALID_ORDER_STATE');
            }

            foreach ($locked->items as $item) {
                $this->inventory->record(Product::query()->withTrashed()->findOrFail($item->product_id), InventoryTransactionType::SaleCancellation,
                    (string) $item->quantity, $locked, "Cancelled order {$locked->order_number}", $by);
            }

            $netPaid = $this->payments->netPaid($locked);
            if ($netPaid->isPositive()) {
                $this->payments->record($locked, ['amount' => (string) $netPaid, 'notes' => 'Refund on cancellation'] + $refund, $by, PaymentRecordType::Refund);
                $locked->refresh();
            }

            $locked->forceFill([
                'order_status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $by->id,
                'cancellation_reason' => $reason,
            ])->save();
            $this->payments->recalculate($locked); // status now reflects the cancellation (e.g. "Refunded")

            return $locked;
        });

        $this->logger->log('order.cancelled', $order, ['reason' => $reason], actor: $by);

        return $order;
    }

    private function assertDiscountAllowed(array $input, User $by): void
    {
        $hasDiscount = filled($input['order_discount_value'] ?? null) && (float) $input['order_discount_value'] > 0
            || collect($input['items'] ?? [])->contains(fn ($i) => filled($i['discount_value'] ?? null) && (float) $i['discount_value'] > 0);

        if ($hasDiscount && ! $by->can('orders.apply_discount')) {
            throw DomainException::notAllowed('You are not allowed to give discounts.', 'DISCOUNT_NOT_ALLOWED');
        }
    }

    private function customer(?int $customerId): Customer
    {
        $customer = $customerId
            ? Customer::query()->find($customerId) // tenant-scoped: another business's customer is "not found"
            : Customer::query()->where('is_walk_in', true)->first();

        if (! $customer || $customer->status !== RecordStatus::Active) {
            throw new DomainException('Customer not found.', 'INVALID_CUSTOMER');
        }

        return $customer;
    }

    /** @return Collection<int, Product> keyed by id */
    private function products(array $items, bool $lock): Collection
    {
        if ($items === []) {
            throw new DomainException('Add at least one product.', 'EMPTY_ORDER');
        }

        $ids = collect($items)->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();

        $query = Product::query()->with('taxRate')->whereIn('id', $ids)->orderBy('id');
        $products = ($lock ? $query->lockForUpdate() : $query)->get()->keyBy('id');

        foreach ($ids as $id) {
            $product = $products->get($id);
            if (! $product || $product->status !== RecordStatus::Active) {
                throw new DomainException("Product #{$id} is not available.", 'INVALID_PRODUCT');
            }
        }

        return $products;
    }

    private function assertStock(array $items, Collection $products): void
    {
        $required = [];
        foreach ($items as $item) {
            $product = $products[(int) $item['product_id']];
            $qty = $this->pricing->quantity($product, $item['quantity']);
            $required[$product->id] = ($required[$product->id] ?? BigDecimal::zero())->plus($qty);
        }

        foreach ($required as $id => $qty) {
            if ($qty->isGreaterThan((string) $products[$id]->stock)) {
                throw DomainException::insufficientStock($products[$id]->name, (string) $products[$id]->stock);
            }
        }
    }

    private function lines(array $items, Collection $products): array
    {
        return array_map(fn (array $item) => [
            'product' => $products[(int) $item['product_id']],
            'quantity' => $item['quantity'],
            'discount_type' => $item['discount_type'] ?? null,
            'discount_value' => $item['discount_value'] ?? null,
        ], array_values($items));
    }
}
