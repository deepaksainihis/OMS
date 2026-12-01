<?php

namespace Tests\Feature\Api;

use App\Enums\RecordStatus;
use App\Models\Order;
use App\Models\PaymentRecord;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Orders\OrderService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

/** After-sale actions from the app: payments, returns (with preview), cancellation, cheques. */
class OrderActionsApiTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $tenant;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->createTenant('ACT');
        $this->product = TenantContext::runAs($this->tenant, function () {
            $p = Product::query()->create(['sku' => 'P1', 'name' => 'Widget', 'selling_price' => '100', 'status' => RecordStatus::Active]);
            app(InventoryService::class)->opening($p, '50');

            return $p;
        });
    }

    private function employee(string $username, string $role): User
    {
        return TenantContext::runAs($this->tenant, function () use ($username, $role) {
            $u = User::query()->create(['name' => ucfirst($username), 'username' => $username, 'password' => 'secret-pass', 'status' => RecordStatus::Active]);
            $u->assignRole($role);

            return $u->refresh();
        });
    }

    private function order(User $by, int $qty = 3, array $payments = []): Order
    {
        return TenantContext::runAs($this->tenant, fn () => app(OrderService::class)->place(
            ['items' => [['product_id' => $this->product->id, 'quantity' => $qty]], 'payments' => $payments], $by));
    }

    private function api(string $username, string $code = 'ACT'): static
    {
        $token = $this->postJson('/api/v1/auth/login', ['business_code' => $code, 'login' => $username, 'password' => 'secret-pass', 'device_name' => 't'])
            ->assertOk()->json('data.token');
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json']);
    }

    public function test_manager_collects_payment_returns_with_refund_and_cancels(): void
    {
        $this->employee('mgr', 'manager');
        $order = $this->order($this->ownerOf($this->tenant), 3); // 300, unpaid
        $item = $order->items->first();

        $this->api('mgr')->postJson("/api/v1/orders/{$order->id}/payments", ['method' => 'online', 'channel' => 'upi', 'reference' => 'UPI-9', 'amount' => '300'])
            ->assertOk()->assertJsonPath('data.payment_status', 'paid')->assertJsonPath('data.balance_due', '0.000');

        $items = [['order_item_id' => $item->id, 'quantity' => 1, 'restock' => true]];
        $preview = $this->api('mgr')->postJson("/api/v1/orders/{$order->id}/returns/preview", ['items' => $items])
            ->assertOk()->json('data');
        $this->assertSame('100.00', $preview['refund_total']);
        $this->assertSame('100.00', $preview['refundable_now']);

        $this->api('mgr')->postJson("/api/v1/orders/{$order->id}/returns", ['items' => $items, 'reason' => 'Damaged box', 'refund' => ['method' => 'cash']])
            ->assertOk()
            ->assertJsonPath('data.order_status', 'partially_returned')
            ->assertJsonPath('data.refunded_total', '100.000')
            ->assertJsonPath('data.items.0.returnable_quantity', '2')
            ->assertJsonPath('data.returns.0.refund_total', '100.000');
        $this->assertSame('48.000', $this->product->refresh()->stock); // 50 − 3 + 1

        $second = $this->order($this->ownerOf($this->tenant), 2, [['method' => 'cash', 'amount' => '200']]);
        $this->api('mgr')->postJson("/api/v1/orders/{$second->id}/cancel", ['reason' => 'Duplicate', 'refund' => ['method' => 'cash']])
            ->assertOk()->assertJsonPath('data.order_status', 'cancelled')->assertJsonPath('data.payment_status', 'refunded');
        $this->assertSame('48.000', $this->product->refresh()->stock);
    }

    public function test_sales_employee_can_collect_payment_but_not_return_or_cancel(): void
    {
        $sales = $this->employee('priya', 'sales_employee');
        $order = $this->order($sales, 1);

        $this->api('priya')->postJson("/api/v1/orders/{$order->id}/payments", ['method' => 'cash', 'amount' => '100'])->assertOk();

        $items = ['items' => [['order_item_id' => $order->items->first()->id, 'quantity' => 1]]];
        $this->api('priya')->postJson("/api/v1/orders/{$order->id}/returns/preview", $items)->assertStatus(403);
        $this->api('priya')->postJson("/api/v1/orders/{$order->id}/returns", $items)->assertStatus(403)->assertJsonPath('error_code', 'ACTION_NOT_ALLOWED');
        $this->api('priya')->postJson("/api/v1/orders/{$order->id}/cancel", ['reason' => 'x'])->assertStatus(403)->assertJsonPath('error_code', 'ACTION_NOT_ALLOWED');
    }

    public function test_actions_only_reach_orders_the_user_may_see(): void
    {
        $this->employee('priya', 'sales_employee');
        $ownerOrder = $this->order($this->ownerOf($this->tenant), 1);

        // Own-orders restriction: the owner's order is invisible to a sales employee.
        $this->api('priya')->postJson("/api/v1/orders/{$ownerOrder->id}/payments", ['method' => 'cash', 'amount' => '10'])->assertNotFound();

        // Another business never reaches it either.
        $other = $this->createTenant('OTHERACT');
        $this->api('owner', 'OTHERACT')->postJson("/api/v1/orders/{$ownerOrder->id}/cancel", ['reason' => 'x'])->assertNotFound();
        $this->api('owner', 'OTHERACT')->postJson("/api/v1/orders/{$ownerOrder->id}/returns", ['items' => [['order_item_id' => 1, 'quantity' => 1]]])->assertNotFound();
        $this->assertNotNull($other);
    }

    public function test_cheque_payment_is_pending_until_settled(): void
    {
        $this->employee('mgr', 'manager');
        $order = $this->order($this->ownerOf($this->tenant), 1);

        $this->api('mgr')->postJson("/api/v1/orders/{$order->id}/payments", ['method' => 'cheque', 'amount' => '100', 'reference' => '000123', 'cheque_bank' => 'SBI', 'cheque_date' => now()->toDateString()])
            ->assertOk()->assertJsonPath('data.payment_status', 'unpaid')->assertJsonPath('data.payments.0.status', 'pending');

        $paymentId = TenantContext::runAs($this->tenant, fn () => PaymentRecord::query()->value('id'));

        // Another business cannot settle it.
        $this->createTenant('OTHERCHQ');
        $this->api('owner', 'OTHERCHQ')->postJson("/api/v1/payments/{$paymentId}/settle", ['cleared' => true])->assertNotFound();

        $this->api('mgr')->postJson("/api/v1/payments/{$paymentId}/settle", ['cleared' => true])
            ->assertOk()->assertJsonPath('data.payment_status', 'paid');
    }

    public function test_validation_and_business_rules_use_the_error_envelope(): void
    {
        $this->employee('mgr', 'manager');
        $order = $this->order($this->ownerOf($this->tenant), 1);

        $this->api('mgr')->postJson("/api/v1/orders/{$order->id}/payments", ['method' => 'online', 'amount' => '10'])
            ->assertStatus(422)->assertJsonPath('error_code', 'INVALID_PAYMENT');   // reference missing
        $this->api('mgr')->postJson("/api/v1/orders/{$order->id}/payments", ['method' => 'cash', 'amount' => '500'])
            ->assertStatus(422)->assertJsonPath('error_code', 'INVALID_PAYMENT');   // more than due
        $this->api('mgr')->postJson("/api/v1/orders/{$order->id}/returns", ['items' => [['order_item_id' => $order->items->first()->id, 'quantity' => 5]]])
            ->assertStatus(422)->assertJsonPath('error_code', 'INVALID_RETURN');    // more than sold
        $this->api('mgr')->postJson("/api/v1/orders/{$order->id}/cancel", [])
            ->assertStatus(422)->assertJsonPath('error_code', 'VALIDATION_FAILED'); // reason required
    }
}
