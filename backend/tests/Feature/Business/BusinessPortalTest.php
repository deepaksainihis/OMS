<?php

namespace Tests\Feature\Business;

use App\Enums\OrderStatus;
use App\Enums\RecordStatus;
use App\Filament\Business\Pages\BusinessSettings;
use App\Filament\Business\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Business\Resources\Orders\Pages\ListOrders;
use App\Filament\Business\Resources\Orders\Pages\ViewOrder;
use App\Filament\Business\Resources\Products\Pages\CreateProduct;
use App\Models\AppRelease;
use App\Models\Customer;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\InventoryService;
use App\Services\Orders\OrderService;
use App\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class BusinessPortalTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('business'));
        $this->tenant = $this->createTenant('SHOP', overrides: ['tax_mode' => 'gst_india', 'state' => 'Maharashtra']);
        $this->owner = $this->ownerOf($this->tenant);
    }

    /** What ResolveTenant does for real requests (Livewire::test skips HTTP middleware). */
    private function as(User $user, Tenant $tenant): void
    {
        $this->actingAs($user, 'web');
        TenantContext::set($tenant);
    }

    private function product(Tenant $tenant, string $sku, string $stock = '10'): Product
    {
        return TenantContext::runAs($tenant, function () use ($sku, $stock) {
            $product = Product::query()->create(['sku' => $sku, 'name' => "Item {$sku}", 'selling_price' => '100', 'status' => RecordStatus::Active]);
            app(InventoryService::class)->opening($product, $stock);

            return $product->refresh();
        });
    }

    private function employee(Tenant $tenant, string $username, string $role): User
    {
        return TenantContext::runAs($tenant, function () use ($username, $role) {
            $user = User::query()->create(['name' => ucfirst($username), 'username' => $username, 'password' => 'secret-pass', 'status' => RecordStatus::Active]);
            $user->assignRole($role);

            return $user->refresh();
        });
    }

    private function order(Tenant $tenant, User $by, Product $product, int $qty = 1, array $extra = []): Order
    {
        return TenantContext::runAs($tenant, fn () => app(OrderService::class)->place(['items' => [['product_id' => $product->id, 'quantity' => $qty]]] + $extra, $by));
    }

    public function test_all_business_pages_render_for_the_owner(): void
    {
        $product = $this->product($this->tenant, 'P1');
        $order = $this->order($this->tenant, $this->owner, $product);
        $customer = TenantContext::runAs($this->tenant, fn () => Customer::query()->first());
        $employee = $this->employee($this->tenant, 'ravi', 'sales_employee');
        app(ActivityLogger::class)->log('auth.login.web', tenantId: $this->tenant->id, actor: $this->owner);
        $this->actingAs($this->owner, 'web');

        foreach ([
            '/business', '/business/products', '/business/products/create', "/business/products/{$product->id}", "/business/products/{$product->id}/edit",
            '/business/product-categories', '/business/stock-movements',
            '/business/customers', '/business/customers/create', "/business/customers/{$customer->id}",
            '/business/orders', "/business/orders/{$order->id}",
            '/business/employees', '/business/employees/create', "/business/employees/{$employee->id}/edit", '/business/roles',
            '/business/tax-rates', '/business/settings', '/business/subscription', '/business/download-app',
            '/business/activity-log', '/business/reports',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_records_of_another_business_return_404(): void
    {
        $other = $this->createTenant('RIVAL');
        $otherOwner = $this->ownerOf($other);
        $theirProduct = $this->product($other, 'THEIRS');
        $theirOrder = $this->order($other, $otherOwner, $theirProduct);
        $theirCustomer = TenantContext::runAs($other, fn () => Customer::query()->first());
        $theirEmployee = $this->employee($other, 'spy', 'manager');

        $this->actingAs($this->owner, 'web');

        foreach ([
            "/business/products/{$theirProduct->id}", "/business/products/{$theirProduct->id}/edit",
            "/business/orders/{$theirOrder->id}", "/business/customers/{$theirCustomer->id}",
            "/business/employees/{$theirEmployee->id}/edit",
        ] as $url) {
            $this->get($url)->assertNotFound();
        }

        // Lists only show this business's data.
        $this->get('/business/products')->assertDontSee('Item THEIRS');
    }

    public function test_sales_employee_is_limited_by_permissions_and_sees_only_own_orders(): void
    {
        $sales = $this->employee($this->tenant, 'priya', 'sales_employee');
        $product = $this->product($this->tenant, 'P1');
        $mine = $this->order($this->tenant, $sales, $product);
        $ownerOrder = $this->order($this->tenant, $this->owner, $product);

        $this->actingAs($sales, 'web');
        foreach (['/business/employees', '/business/settings', '/business/roles', '/business/stock-movements', '/business/subscription'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get("/business/orders/{$ownerOrder->id}")->assertNotFound();

        $this->as($sales, $this->tenant);
        Livewire::test(ListOrders::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$ownerOrder]);
    }

    public function test_creating_a_product_records_opening_stock_and_respects_the_plan_limit(): void
    {
        $this->as($this->owner, $this->tenant);

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'Phone case', 'sku' => 'CASE-1', 'unit' => 'pcs', 'selling_price' => '299', 'status' => 'active', 'opening_stock' => 12])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::query()->where('sku', 'CASE-1')->sole();
        $this->assertSame('12.000', $product->stock);
        $this->assertSame(1, InventoryTransaction::query()->where('product_id', $product->id)->count());

        // Duplicate SKU in the same business is rejected.
        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'Dup', 'sku' => 'CASE-1', 'unit' => 'pcs', 'selling_price' => '1', 'status' => 'active'])
            ->call('create')
            ->assertHasFormErrors(['sku' => 'unique']);

        // Plan limit (from the subscription snapshot) blocks the next active product.
        TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $this->tenant->id)->update(['plan_snapshot->product_limit' => 1]));
        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'Over limit', 'sku' => 'OVER-1', 'unit' => 'pcs', 'selling_price' => '1', 'status' => 'active'])
            ->call('create');
        $this->assertFalse(Product::query()->where('sku', 'OVER-1')->exists());
    }

    public function test_owner_creates_employee_with_role_within_the_employee_limit(): void
    {
        $this->as($this->owner, $this->tenant);

        Livewire::test(CreateEmployee::class)
            ->fillForm(['name' => 'Neha', 'username' => 'neha', 'mobile' => '9000011111', 'role' => 'manager', 'status' => 'active',
                'password' => 'Secret@123', 'password_confirmation' => 'Secret@123'])
            ->call('create')
            ->assertHasNoFormErrors();

        $neha = User::query()->where('username', 'neha')->sole();
        $this->assertTrue($neha->hasRole('manager'));
        $this->assertTrue($neha->can('orders.view_all'));

        // The test plan allows 5 employees.
        foreach (range(1, 4) as $i) {
            $this->employee($this->tenant, "staff{$i}", 'sales_employee');
        }
        TenantContext::set($this->tenant);
        Livewire::test(CreateEmployee::class)
            ->fillForm(['name' => 'Sixth', 'username' => 'sixth', 'role' => 'sales_employee', 'status' => 'active',
                'password' => 'Secret@123', 'password_confirmation' => 'Secret@123'])
            ->call('create');
        $this->assertFalse(User::query()->where('username', 'sixth')->exists());
    }

    public function test_order_page_records_payment_return_and_cancellation(): void
    {
        $product = $this->product($this->tenant, 'P1', '10');
        $order = $this->order($this->tenant, $this->owner, $product, 2); // 2 × 100, no tax rate
        $this->as($this->owner, $this->tenant);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('recordPayment', ['method' => 'online', 'channel' => 'upi', 'reference' => 'UPI-123', 'amount' => '200'])
            ->assertHasNoActionErrors();
        $this->assertSame('paid', $order->refresh()->payment_status->value);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('returnItems', [
                'items' => [['order_item_id' => $order->items->first()->id, 'quantity' => 1, 'restock' => true]],
                'reason' => 'Wrong size', 'refund_now' => true, 'method' => 'cash',
            ])
            ->assertHasNoActionErrors();
        $order->refresh();
        $this->assertSame(OrderStatus::PartiallyReturned, $order->order_status);
        $this->assertSame('100.000', $order->refunded_total);
        $this->assertSame('9.000', $product->refresh()->stock);

        $fresh = $this->order($this->tenant, $this->owner, $product, 1);
        Livewire::test(ViewOrder::class, ['record' => $fresh->getRouteKey()])
            ->callAction('cancelOrder', ['reason' => 'Duplicate'])
            ->assertHasNoActionErrors();
        $this->assertSame(OrderStatus::Cancelled, $fresh->refresh()->order_status);
        $this->assertSame('9.000', $product->refresh()->stock);
    }

    public function test_settings_enable_guest_mode_and_lock_currency_after_orders(): void
    {
        $this->as($this->owner, $this->tenant);

        Livewire::test(BusinessSettings::class)
            ->fillForm(['currency_code' => 'USD', 'tax_mode' => 'gst_india', 'state' => 'Maharashtra', 'mobile' => '9000000000', 'email' => 'shop@test.local',
                'max_line_discount_pct' => 20, 'max_order_discount_pct' => 10, 'guest_mode' => true, 'guest_pin' => '4321'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('USD', $this->tenant->refresh()->currency_code);
        $this->assertNotNull($this->tenant->setup_completed_at);
        $guest = User::query()->where('is_guest', true)->sole();
        $this->assertTrue(Hash::check('4321', $guest->pin));
        $this->assertTrue($guest->hasRole('guest'));

        // After the first order the currency can no longer change.
        $this->order($this->tenant, $this->owner, $this->product($this->tenant, 'P1'));
        TenantContext::set($this->tenant->refresh());
        Livewire::test(BusinessSettings::class)
            ->fillForm(['currency_code' => 'EUR', 'tax_mode' => 'gst_india', 'state' => 'Maharashtra', 'mobile' => '9000000000', 'email' => 'shop@test.local',
                'max_line_discount_pct' => 20, 'max_order_discount_pct' => 10])
            ->call('save');
        $this->assertSame('USD', $this->tenant->refresh()->currency_code);
    }

    public function test_apk_download_serves_latest_release_to_signed_in_users_only(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('apk/oms.apk', 'APK-BYTES');
        AppRelease::query()->create(['version_name' => '1.0.0', 'version_code' => 1, 'file_path' => 'apk/oms.apk', 'status' => RecordStatus::Active, 'released_at' => now()]);

        $this->get('/business/app/download')->assertRedirect();

        $this->actingAs($this->owner, 'web')->get('/business/app/download')
            ->assertOk()->assertDownload('oms-1.0.0.apk');
    }
}
