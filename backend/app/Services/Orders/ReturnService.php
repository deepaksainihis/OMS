<?php

namespace App\Services\Orders;

use App\Enums\InventoryTransactionType;
use App\Enums\OrderStatus;
use App\Enums\PaymentRecordType;
use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\InventoryService;
use App\Services\NumberSequenceService;
use App\Services\Pricing\PricingService;
use App\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Partial / full sales returns.
 *  - Returned quantity ≤ sold − already returned (checked under row lock).
 *  - Refund value is pro rata from the STORED line values (after line and
 *    order discounts, incl. tax). Returning the last units of a line takes
 *    the exact remainder, so rounding never drifts.
 *  - restock=true writes a "sales_return" ledger entry; damaged goods are not restocked.
 *  - Optional refund payment (cash / cheque / online) is recorded with it.
 */
class ReturnService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly NumberSequenceService $numbers,
        private readonly PaymentService $payments,
        private readonly PricingService $pricing,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Refund preview for a planned return (nothing is written). Uses exactly the
     * same pro-rata / remainder / round-off rules as create().
     *
     * @return array{lines: array, refund_total: string, refundable_now: string, fully_returned: bool}
     */
    public function preview(Order $order, array $items): array
    {
        $items = array_values(array_filter($items, fn ($i) => filled($i['quantity'] ?? null) && (float) $i['quantity'] > 0));
        if ($items === []) {
            throw new DomainException('Choose at least one item and quantity to return.', 'EMPTY_RETURN');
        }
        if (! in_array($order->order_status, [OrderStatus::Confirmed, OrderStatus::PartiallyReturned], true)) {
            throw new DomainException('This order cannot be returned.', 'INVALID_ORDER_STATE');
        }

        $d = TenantContext::tenant()->currencyDecimals();
        $orderItems = $order->items()->get()->keyBy('id');
        $returnedAfter = $orderItems->map(fn (OrderItem $i) => BigDecimal::of((string) $i->returned_quantity));
        $lines = [];
        $total = BigDecimal::zero()->toScale($d);

        foreach ($items as $row) {
            $item = $orderItems->get((int) $row['order_item_id']) ?? throw new DomainException('Item does not belong to this order.', 'INVALID_RETURN');
            $qty = $this->pricing->quantity(Product::query()->withTrashed()->findOrFail($item->product_id), $row['quantity']);
            $remaining = BigDecimal::of((string) $item->quantity)->minus((string) $item->returned_quantity);

            if ($qty->isGreaterThan($remaining)) {
                throw new DomainException("Only {$remaining} of {$item->product_name} can still be returned.", 'INVALID_RETURN');
            }

            [$taxable, $tax] = $this->refundFor($item, $qty, $remaining, $d);
            $returnedAfter[$item->id] = $returnedAfter[$item->id]->plus($qty);
            $total = $total->plus($taxable)->plus($tax);
            $lines[] = ['order_item_id' => $item->id, 'product_name' => $item->product_name, 'quantity' => (string) $qty, 'refund' => (string) $taxable->plus($tax)];
        }

        $fully = $orderItems->every(fn (OrderItem $i) => $returnedAfter[$i->id]->isGreaterThanOrEqualTo((string) $i->quantity));
        if ($fully) {
            $total = $total->plus((string) $order->round_off);
        }

        return [
            'lines' => $lines,
            'refund_total' => (string) $total,
            'refundable_now' => (string) BigDecimal::min($total, $this->payments->netPaid($order))->toScale($d),
            'fully_returned' => $fully,
        ];
    }

    /**
     * @param  array<int, array{order_item_id: int, quantity: mixed, restock?: bool}>  $items
     * @param  array|null  $refund  payment data (method, reference …); amount defaults to the refund value (capped at the amount paid)
     */
    public function create(Order $order, array $items, User $by, ?string $reason = null, ?array $refund = null): SalesReturn
    {
        if (! $by->can('returns.create')) {
            throw DomainException::notAllowed('You are not allowed to process returns.');
        }

        $items = array_values(array_filter($items, fn ($i) => filled($i['quantity'] ?? null) && (float) $i['quantity'] > 0));
        if ($items === []) {
            throw new DomainException('Choose at least one item and quantity to return.', 'EMPTY_RETURN');
        }

        $decimals = TenantContext::tenant()->currencyDecimals();

        $salesReturn = DB::transaction(function () use ($order, $items, $by, $reason, $refund, $decimals): SalesReturn {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! in_array($locked->order_status, [OrderStatus::Confirmed, OrderStatus::PartiallyReturned], true)) {
                throw new DomainException('This order cannot be returned.', 'INVALID_ORDER_STATE');
            }

            $orderItems = OrderItem::query()->where('order_id', $locked->id)->lockForUpdate()->get()->keyBy('id');

            $salesReturn = (new SalesReturn)->forceFill([
                'order_id' => $locked->id,
                'return_number' => $this->numbers->next(NumberSequenceService::SALES_RETURN),
                'reason' => $reason,
                'taxable_total' => '0',
                'tax_total' => '0',
                'refund_total' => '0',
                'created_by' => $by->id,
            ]);
            $salesReturn->save();

            $taxableTotal = $taxTotal = BigDecimal::zero()->toScale($decimals);

            foreach ($items as $row) {
                /** @var OrderItem|null $item */
                $item = $orderItems->get((int) $row['order_item_id']) ?? throw new DomainException('Item does not belong to this order.', 'INVALID_RETURN');
                $product = Product::query()->withTrashed()->findOrFail($item->product_id);
                $qty = $this->pricing->quantity($product, $row['quantity']);
                $remaining = BigDecimal::of((string) $item->quantity)->minus((string) $item->returned_quantity);

                if ($qty->isGreaterThan($remaining)) {
                    throw new DomainException("Only {$remaining} of {$item->product_name} can still be returned.", 'INVALID_RETURN');
                }

                [$taxable, $tax] = $this->refundFor($item, $qty, $remaining, $decimals);

                (new SalesReturnItem)->forceFill([
                    'sales_return_id' => $salesReturn->id,
                    'order_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'quantity' => (string) $qty,
                    'taxable_amount' => (string) $taxable,
                    'tax_amount' => (string) $tax,
                    'refund_amount' => (string) $taxable->plus($tax),
                    'restock' => (bool) ($row['restock'] ?? true),
                ])->save();

                $item->forceFill(['returned_quantity' => (string) BigDecimal::of((string) $item->returned_quantity)->plus($qty)])->save();

                if ($row['restock'] ?? true) {
                    $this->inventory->record($product, InventoryTransactionType::SalesReturn, (string) $qty, $salesReturn, "Return {$salesReturn->return_number}", $by);
                }

                $taxableTotal = $taxableTotal->plus($taxable);
                $taxTotal = $taxTotal->plus($tax);
            }

            $fullyReturned = $orderItems->every(fn (OrderItem $i) => BigDecimal::of((string) $i->returned_quantity)->isGreaterThanOrEqualTo((string) $i->quantity));
            $refundTotal = $taxableTotal->plus($taxTotal);

            // The order-level round-off belongs to the last return, so a full return refunds the exact total.
            if ($fullyReturned) {
                $refundTotal = $refundTotal->plus((string) $locked->round_off);
            }

            $salesReturn->forceFill([
                'taxable_total' => (string) $taxableTotal,
                'tax_total' => (string) $taxTotal,
                'refund_total' => (string) $refundTotal,
            ])->save();

            $locked->forceFill([
                'returned_total' => (string) BigDecimal::of((string) $locked->returned_total)->plus($refundTotal),
                'order_status' => $fullyReturned ? OrderStatus::Returned : OrderStatus::PartiallyReturned,
            ])->save();
            $this->payments->recalculate($locked);

            if ($refund !== null && filled($refund['method'] ?? null)) {
                $amount = $refund['amount'] ?? null;
                $amount = filled($amount) ? BigDecimal::of((string) $amount) : BigDecimal::min($refundTotal, $this->payments->netPaid($locked));
                if ($amount->isPositive()) {
                    $this->payments->record($locked, ['amount' => (string) $amount] + $refund, $by, PaymentRecordType::Refund, $salesReturn);
                }
            }

            return $salesReturn;
        });

        $this->logger->log('order.returned', $order, ['return' => $salesReturn->return_number, 'refund_total' => $salesReturn->refund_total], actor: $by);

        return $salesReturn->load('items');
    }

    /**
     * Pro-rata refund for $qty of a line; the last units take the exact remainder.
     *
     * @return array{0: BigDecimal, 1: BigDecimal} [taxable, tax]
     */
    private function refundFor(OrderItem $item, BigDecimal $qty, BigDecimal $remaining, int $d): array
    {
        $alreadyTaxable = BigDecimal::of((string) (SalesReturnItem::query()->where('order_item_id', $item->id)->sum('taxable_amount') ?: '0'));
        $alreadyTax = BigDecimal::of((string) (SalesReturnItem::query()->where('order_item_id', $item->id)->sum('tax_amount') ?: '0'));

        if ($qty->isEqualTo($remaining)) {
            return [
                BigDecimal::of((string) $item->taxable_amount)->minus($alreadyTaxable)->toScale($d, RoundingMode::HalfUp),
                BigDecimal::of((string) $item->tax_amount)->minus($alreadyTax)->toScale($d, RoundingMode::HalfUp),
            ];
        }

        $sold = (string) $item->quantity;

        return [
            BigDecimal::of((string) $item->taxable_amount)->multipliedBy($qty)->dividedBy($sold, $d, RoundingMode::HalfUp),
            BigDecimal::of((string) $item->tax_amount)->multipliedBy($qty)->dividedBy($sold, $d, RoundingMode::HalfUp),
        ];
    }
}
