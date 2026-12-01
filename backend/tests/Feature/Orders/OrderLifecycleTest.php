<?php

namespace Tests\Feature\Orders;

use App\Enums\InventoryTransactionType;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentRecordStatus;
use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\TaxRate;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Orders\OrderService;
use App\Services\Orders\PaymentService;
use App\Services\Orders\ReturnService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->createTenant('ORD', overrides: ['tax_mode' => 'gst_india', 'state' => 'Maharashtra']);
        $this->owner = $this->ownerOf($this->tenant);
        TenantContext::set($this->tenant);
    }

    private function product(string $sku, string $price, string $stock, ?string $taxName = 'GST 18%', string $unit = 'pcs'): Product
    {
        $product = Product::query()->create([
            'sku' => $sku, 'name' => "Item {$sku}", 'unit' => $unit, 'selling_price' => $price, 'status' => RecordStatus::Active,
            'tax_rate_id' => $taxName ? TaxRate::query()->where('name', $taxName)->value('id') : null,
        ]);
        app(InventoryService::class)->opening($product, $stock);

        return $product->refresh();
    }

    private function orders(): OrderService
    {
        return app(OrderService::class);
    }

    public function test_placing_an_order_prices_on_server_snapshots_items_and_deducts_stock(): void
    {
        $phone = $this->product('PH', '14999', '5');
        $cable = $this->product('CB', '249', '50');

        $order = $this->orders()->place([
            'items' => [
                ['product_id' => $phone->id, 'quantity' => 1],
                ['product_id' => $cable->id, 'quantity' => 2, 'discount_type' => 'fixed', 'discount_value' => '49'],
            ],
            'payments' => [
                ['method' => 'cash', 'amount' => '10000'],
                ['method' => 'online', 'channel' => 'upi', 'reference' => 'UPI-998877', 'amount' => '8156.64'],
            ],
            // client-sent totals must be ignored
            'total_amount' => '1.00',
        ], $this->owner);

        $this->assertMatchesRegularExpression('/^ORD-\d{4}-000001$/', $order->order_number);
        $this->assertSame('15448.000', $order->subtotal);            // 14999 + (498 − 49)
        $this->assertSame('2780.640', $order->tax_amount);
        $this->assertSame('18228.640', $order->total_amount);
        $this->assertSame('Walk-in Customer', $order->customer_snapshot['name']);
        $this->assertSame(OrderPaymentStatus::PartiallyPaid, $order->refresh()->payment_status);

        $this->assertSame('4.000', $phone->refresh()->stock);
        $this->assertSame('48.000', $cable->refresh()->stock);
        $this->assertSame(2, InventoryTransaction::query()->where('transaction_type', InventoryTransactionType::Sale)->count());

        // Historical snapshot: later price changes do not alter the order.
        $phone->update(['selling_price' => '12999', 'name' => 'Renamed phone']);
        $item = $order->items()->where('product_id', $phone->id)->first();
        $this->assertSame('14999.000', $item->unit_price);
        $this->assertSame('Item PH', $item->product_name);
    }

    public function test_insufficient_stock_rolls_back_everything(): void
    {
        $product = $this->product('LOW', '100', '2');

        try {
            $this->orders()->place(['items' => [['product_id' => $product->id, 'quantity' => 1], ['product_id' => $product->id, 'quantity' => 2]]], $this->owner);
            $this->fail('Expected insufficient stock');
        } catch (DomainException $e) {
            $this->assertSame('INSUFFICIENT_STOCK', $e->errorCode);
        }

        $this->assertSame(0, Order::query()->count());
        $this->assertSame('2.000', $product->refresh()->stock);
    }

    public function test_other_tenants_products_and_customers_are_rejected(): void
    {
        $other = $this->createTenant('OTHER');
        [$foreignProduct, $foreignCustomer] = TenantContext::runAs($other, fn () => [
            Product::query()->create(['sku' => 'F', 'name' => 'Foreign', 'selling_price' => '1', 'status' => RecordStatus::Active]),
            Customer::query()->create(['name' => 'Foreign customer', 'status' => RecordStatus::Active]),
        ]);
        $mine = $this->product('MINE', '10', '10');

        foreach ([
            ['items' => [['product_id' => $foreignProduct->id, 'quantity' => 1]]],
            ['customer_id' => $foreignCustomer->id, 'items' => [['product_id' => $mine->id, 'quantity' => 1]]],
        ] as $input) {
            try {
                $this->orders()->place($input, $this->owner);
                $this->fail('Cross-tenant reference accepted');
            } catch (DomainException $e) {
                $this->assertContains($e->errorCode, ['INVALID_PRODUCT', 'INVALID_CUSTOMER']);
            }
        }
    }

    public function test_idempotency_key_prevents_duplicate_orders(): void
    {
        $product = $this->product('IDEM', '100', '10');
        $input = ['items' => [['product_id' => $product->id, 'quantity' => 1]]];

        $first = $this->orders()->place($input, $this->owner, 'key-123');
        $second = $this->orders()->place($input, $this->owner, 'key-123');

        $this->assertSame($first->id, $second->id);
        $this->assertSame('9.000', $product->refresh()->stock);
    }

    public function test_permissions_and_guest_rules_are_enforced(): void
    {
        $product = $this->product('PERM', '100', '10');

        $stockManager = User::query()->create(['name' => 'Stock', 'username' => 'stock', 'password' => 'x', 'status' => RecordStatus::Active]);
        $stockManager->assignRole('stock_manager');

        $guest = new User(['name' => 'Guest', 'username' => 'guest', 'password' => 'x', 'status' => RecordStatus::Active]);
        $guest->forceFill(['is_guest' => true])->save();
        $guest->assignRole('guest');

        $cases = [
            [$stockManager, ['items' => [['product_id' => $product->id, 'quantity' => 1]]], 'ACTION_NOT_ALLOWED'],
            [$guest, ['guest_name' => 'Ravi', 'items' => [['product_id' => $product->id, 'quantity' => 1, 'discount_type' => 'fixed', 'discount_value' => 5]]], 'DISCOUNT_NOT_ALLOWED'],
            [$guest, ['items' => [['product_id' => $product->id, 'quantity' => 1]]], 'GUEST_NAME_REQUIRED'],
        ];

        foreach ($cases as [$user, $input, $code]) {
            try {
                $this->orders()->place($input, $user);
                $this->fail("Expected {$code}");
            } catch (DomainException $e) {
                $this->assertSame($code, $e->errorCode);
            }
        }

        $order = $this->orders()->place(['guest_name' => 'Ravi', 'items' => [['product_id' => $product->id, 'quantity' => 1]]], $guest);
        $this->assertSame('Ravi', $order->guest_name);
    }

    public function test_payment_reference_rules_and_overpayment(): void
    {
        $product = $this->product('PAY', '1000', '10', null);
        $order = $this->orders()->place(['items' => [['product_id' => $product->id, 'quantity' => 1]]], $this->owner);
        $payments = app(PaymentService::class);

        foreach ([
            ['method' => 'online', 'channel' => 'upi', 'amount' => '100'],              // missing reference
            ['method' => 'cheque', 'reference' => '123', 'amount' => '100'],          // missing bank/date
            ['method' => 'cash', 'amount' => '1000.01'],                               // overpayment
        ] as $bad) {
            try {
                $payments->record($order, $bad, $this->owner);
                $this->fail('Invalid payment accepted');
            } catch (DomainException $e) {
                $this->assertSame('INVALID_PAYMENT', $e->errorCode);
            }
        }

        // A cheque stays pending (not counted as paid) until it clears.
        $cheque = $payments->record($order, ['method' => 'cheque', 'reference' => '004512', 'cheque_bank' => 'HDFC', 'cheque_date' => now()->toDateString(), 'amount' => '1000'], $this->owner);
        $this->assertSame(PaymentRecordStatus::Pending, $cheque->payment_status);
        $this->assertSame(OrderPaymentStatus::Unpaid, $order->refresh()->payment_status);

        $payments->settleCheque($cheque, cleared: true);
        $this->assertSame(OrderPaymentStatus::Paid, $order->refresh()->payment_status);
    }

    public function test_cancellation_restores_stock_and_refunds_payment(): void
    {
        $product = $this->product('CAN', '500', '10', null);
        $order = $this->orders()->place(['items' => [['product_id' => $product->id, 'quantity' => 3]], 'payments' => [['method' => 'cash', 'amount' => '1500']]], $this->owner);

        $this->orders()->cancel($order, $this->owner, 'Customer changed mind');

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->order_status);
        $this->assertSame('10.000', $product->refresh()->stock);
        $this->assertSame('1500.000', $order->refunded_total);

        $this->expectException(DomainException::class);
        $this->orders()->cancel($order, $this->owner, 'again');
    }

    public function test_partial_then_full_return_refunds_exactly_and_restocks(): void
    {
        $product = $this->product('RET', '1000', '10'); // 18% GST
        $order = $this->orders()->place([
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'order_discount_type' => 'fixed', 'order_discount_value' => '100',
            'payments' => [['method' => 'cash', 'amount' => '3422.00']],
        ], $this->owner);
        $this->assertSame('3422.000', $order->total_amount); // (3000 − 100) × 1.18
        $item = $order->items->first();
        $returns = app(ReturnService::class);

        // 1 unit back, restocked, cash refund
        $first = $returns->create($order, [['order_item_id' => $item->id, 'quantity' => 1, 'restock' => true]], $this->owner, 'Defective', ['method' => 'cash']);
        $this->assertSame('1140.670', $first->refund_total);          // 3422 / 3, half-up
        $this->assertSame(OrderStatus::PartiallyReturned, $order->refresh()->order_status);
        $this->assertSame('8.000', $product->refresh()->stock);

        // Remaining 2 units, damaged → not restocked; refund is the exact remainder.
        $second = $returns->create($order, [['order_item_id' => $item->id, 'quantity' => 2, 'restock' => false]], $this->owner);
        $this->assertSame('2281.330', $second->refund_total);
        $this->assertSame(OrderStatus::Returned, $order->refresh()->order_status);
        $this->assertSame('3422.000', $order->returned_total);
        $this->assertSame('8.000', $product->refresh()->stock);

        $this->expectException(DomainException::class);
        $returns->create($order, [['order_item_id' => $item->id, 'quantity' => 1]], $this->owner);
    }

    public function test_cannot_return_more_than_sold(): void
    {
        $product = $this->product('OVR', '10', '10', null);
        $order = $this->orders()->place(['items' => [['product_id' => $product->id, 'quantity' => 2]]], $this->owner);

        $this->expectException(DomainException::class);
        app(ReturnService::class)->create($order, [['order_item_id' => $order->items->first()->id, 'quantity' => 3]], $this->owner);
    }
}
