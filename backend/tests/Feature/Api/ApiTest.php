<?php

namespace Tests\Feature\Api;

use App\Enums\RecordStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\BusinessService;
use App\Services\InventoryService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->createTenant('ALPHA', overrides: ['tax_mode' => 'gst_india', 'state' => 'Maharashtra']);
        $this->b = $this->createTenant('BETA');
    }

    private function login(string $code = 'ALPHA', string $login = 'owner', string $password = 'secret-pass')
    {
        return $this->postJson('/api/v1/auth/login', ['business_code' => $code, 'login' => $login, 'password' => $password, 'device_name' => 'test-phone']);
    }

    private function token(string $code = 'ALPHA', string $login = 'owner'): string
    {
        return $this->login($code, $login)->assertOk()->json('data.token');
    }

    private function api(string $token): static
    {
        $this->app['auth']->forgetGuards(); // each call authenticates from its own token

        return $this->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json']);
    }

    private function product(Tenant $tenant, string $sku, string $price = '100', string $stock = '10', ?string $barcode = null): Product
    {
        return TenantContext::runAs($tenant, function () use ($sku, $price, $stock, $barcode) {
            $p = Product::query()->create(['sku' => $sku, 'name' => "Item {$sku}", 'selling_price' => $price, 'status' => RecordStatus::Active]);
            if ($barcode) {
                ProductBarcode::query()->create(['product_id' => $p->id, 'barcode' => $barcode, 'barcode_type' => 'ean13']);
            }
            app(InventoryService::class)->opening($p, $stock);

            return $p->refresh();
        });
    }

    private function employee(Tenant $tenant, string $username, string $role, array $extra = []): User
    {
        return TenantContext::runAs($tenant, function () use ($username, $role, $extra) {
            $u = User::query()->create($extra + ['name' => ucfirst($username), 'username' => $username, 'password' => 'secret-pass', 'status' => RecordStatus::Active]);
            $u->assignRole($role);

            return $u;
        });
    }

    // ------------------------------------------------------------------ auth

    public function test_login_with_username_email_or_mobile_returns_token_and_session(): void
    {
        $owner = $this->ownerOf($this->a);

        foreach (['owner', $owner->email, $owner->mobile] as $identifier) {
            $this->login('alpha', $identifier)->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.business.code', 'ALPHA')
                ->assertJsonPath('data.business.currency_code', 'INR')
                ->assertJsonPath('data.user.is_owner', true)
                ->assertJsonPath('data.features.invoice', true)
                ->assertJsonStructure(['data' => ['token', 'expires_at', 'user' => ['permissions'], 'settings' => ['units'], 'access' => ['code']]]);
        }
    }

    public function test_bad_credentials_are_generic_and_identifiers_do_not_cross_businesses(): void
    {
        foreach ([['ALPHA', 'owner', 'wrong'], ['NOPE', 'owner', 'secret-pass'], ['ALPHA', 'ghost', 'secret-pass']] as [$code, $login, $pw]) {
            $this->login($code, $login, $pw)->assertStatus(401)->assertJsonPath('error_code', 'INVALID_CREDENTIALS');
        }

        // BETA's owner has the same username but a different password → cannot use it on ALPHA.
        TenantContext::runAs($this->b, fn () => $this->ownerOf($this->b)->forceFill(['password' => 'beta-pass'])->save());
        $this->login('ALPHA', 'owner', 'beta-pass')->assertStatus(401);
    }

    public function test_inactive_user_and_blocked_business_cannot_sign_in(): void
    {
        $this->employee($this->a, 'gone', 'sales_employee', ['status' => RecordStatus::Inactive]);
        $this->login('ALPHA', 'gone')->assertStatus(403)->assertJsonPath('error_code', 'USER_INACTIVE');

        $pending = $this->createTenant('PENDING', activate: false);
        $this->login('PENDING')->assertStatus(403)->assertJsonPath('error_code', 'SUBSCRIPTION_PENDING_PAYMENT');
    }

    public function test_suspension_blocks_existing_tokens_but_me_still_explains_why(): void
    {
        $token = $this->token();
        app(BusinessService::class)->suspend($this->a, 'Audit', $this->superAdmin());

        $this->api($token)->getJson('/api/v1/products')->assertStatus(403)->assertJsonPath('error_code', 'TENANT_SUSPENDED');
        $this->api($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.access.code', 'TENANT_SUSPENDED');
    }

    public function test_expired_or_revoked_tokens_are_rejected(): void
    {
        $token = $this->token();

        $this->travelTo(Carbon::now()->addDays(31));
        $this->api($token)->getJson('/api/v1/products')->assertStatus(401)->assertJsonPath('error_code', 'UNAUTHENTICATED');
        $this->travelBack();

        $token = $this->token();
        $this->api($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->api($token)->getJson('/api/v1/products')->assertStatus(401);
    }

    public function test_guest_login_requires_guest_mode_and_correct_pin(): void
    {
        TenantContext::runAs($this->a, function () {
            $guest = new User(['name' => 'Guest', 'username' => 'guest-device', 'password' => 'x', 'status' => RecordStatus::Active]);
            $guest->forceFill(['is_guest' => true, 'pin' => '2468'])->save();
            $guest->assignRole('guest');
        });

        $body = ['business_code' => 'ALPHA', 'pin' => '2468', 'device_name' => 'counter'];
        $this->postJson('/api/v1/auth/guest-login', $body)->assertStatus(401); // guest mode still off

        TenantContext::runAs($this->a, fn () => TenantSetting::put('guest_mode', '1'));
        $this->postJson('/api/v1/auth/guest-login', ['pin' => '0000'] + $body)->assertStatus(401);

        $response = $this->postJson('/api/v1/auth/guest-login', $body)->assertOk()->assertJsonPath('data.user.is_guest', true);
        $this->assertTrue(Carbon::parse($response->json('data.expires_at'))->lte(now()->endOfDay()->addDay()));
    }

    // -------------------------------------------------------- tenant isolation

    public function test_a_token_never_reaches_another_business(): void
    {
        $theirs = $this->product($this->b, 'B-1', barcode: '9999999999999');
        $theirOrderId = TenantContext::runAs($this->b, fn () => app(\App\Services\Orders\OrderService::class)
            ->place(['items' => [['product_id' => $theirs->id, 'quantity' => 1]]], $this->ownerOf($this->b))->id);
        $theirCustomer = TenantContext::runAs($this->b, fn () => Customer::query()->create(['name' => 'Beta Buyer', 'status' => RecordStatus::Active]));
        $mine = $this->product($this->a, 'A-1');

        $token = $this->token();

        $this->api($token)->getJson("/api/v1/products/{$theirs->id}")->assertStatus(404)->assertJsonPath('error_code', 'NOT_FOUND');
        $this->api($token)->getJson('/api/v1/products/lookup?code=9999999999999')->assertStatus(404);
        $this->api($token)->getJson("/api/v1/orders/{$theirOrderId}")->assertStatus(404);
        $this->api($token)->getJson('/api/v1/products?search=B-1')->assertOk()->assertJsonCount(0, 'data');
        $this->api($token)->getJson('/api/v1/customers?search=Beta')->assertOk()->assertJsonCount(0, 'data');

        // Ordering with another business's product / customer is rejected.
        $this->api($token)->postJson('/api/v1/orders', ['items' => [['product_id' => $theirs->id, 'quantity' => 1]]])
            ->assertStatus(422)->assertJsonPath('error_code', 'INVALID_PRODUCT');
        $this->api($token)->postJson('/api/v1/orders', ['customer_id' => $theirCustomer->id, 'items' => [['product_id' => $mine->id, 'quantity' => 1]]])
            ->assertStatus(422)->assertJsonPath('error_code', 'INVALID_CUSTOMER');

        // A forged tenant_id in the body or headers is ignored.
        $id = $this->api($token)->withHeader('X-Tenant-Id', (string) $this->b->id)
            ->postJson('/api/v1/orders', ['tenant_id' => $this->b->id, 'items' => [['product_id' => $mine->id, 'quantity' => 1]]])
            ->assertCreated()->json('data.id');
        $this->assertSame($this->a->id, TenantContext::bypass(fn () => Order::query()->findOrFail($id)->tenant_id));
    }

    // --------------------------------------------------------------- ordering

    public function test_quote_and_order_are_priced_on_the_server(): void
    {
        $product = $this->product($this->a, 'P-1', '1000');
        TenantContext::runAs($this->a, fn () => $product->update(['tax_rate_id' => \App\Models\TaxRate::query()->where('name', 'GST 18%')->value('id')]));
        $token = $this->token();
        $cart = ['items' => [['product_id' => $product->id, 'quantity' => 2, 'discount_type' => 'percentage', 'discount_value' => 10]], 'total_amount' => '1.00'];

        $this->api($token)->postJson('/api/v1/orders/quote', $cart)->assertOk()
            ->assertJsonPath('data.subtotal', '1800.00')
            ->assertJsonPath('data.tax_amount', '324.00')
            ->assertJsonPath('data.cgst_total', '162.00')
            ->assertJsonPath('data.total_amount', '2124.00');

        $this->api($token)->withHeader('Idempotency-Key', 'order-abc-12345')->postJson('/api/v1/orders', $cart + [
            'payments' => [['method' => 'online', 'channel' => 'upi', 'reference' => 'UPI-1', 'amount' => '2124']],
        ])->assertCreated()
            ->assertJsonPath('data.total_amount', '2124.000')
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.items.0.product_name', 'Item P-1');

        // Retry with the same key → same order, stock deducted once.
        $this->api($token)->withHeader('Idempotency-Key', 'order-abc-12345')->postJson('/api/v1/orders', $cart)->assertCreated();
        $this->assertSame(1, TenantContext::runAs($this->a, fn () => Order::query()->count()));
        $this->assertSame('8.000', $product->refresh()->stock);
    }

    public function test_api_errors_use_the_standard_envelope(): void
    {
        $product = $this->product($this->a, 'LOW', stock: '1');
        $token = $this->token();

        $this->api($token)->postJson('/api/v1/orders', ['items' => []])
            ->assertStatus(422)->assertJsonPath('error_code', 'VALIDATION_FAILED')->assertJsonStructure(['errors' => ['items']]);

        $this->api($token)->postJson('/api/v1/orders', ['items' => [['product_id' => $product->id, 'quantity' => 5]]])
            ->assertStatus(422)->assertJsonPath('error_code', 'INSUFFICIENT_STOCK');

        $this->api($token)->postJson('/api/v1/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]], 'payments' => [['method' => 'online', 'amount' => '1']]])
            ->assertStatus(422)->assertJsonPath('error_code', 'INVALID_PAYMENT');
    }

    public function test_permissions_apply_to_the_api(): void
    {
        $product = $this->product($this->a, 'P-1');
        $this->employee($this->a, 'stock', 'stock_manager');
        $this->employee($this->a, 'priya', 'sales_employee');

        $stockToken = $this->token('ALPHA', 'stock');
        $this->api($stockToken)->postJson('/api/v1/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])
            ->assertStatus(403)->assertJsonPath('error_code', 'ACTION_NOT_ALLOWED');

        // A sales employee only sees the orders they created.
        $ownerToken = $this->token();
        $this->api($ownerToken)->postJson('/api/v1/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])->assertCreated();
        $salesToken = $this->token('ALPHA', 'priya');
        $this->api($salesToken)->postJson('/api/v1/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])->assertCreated();

        $this->api($salesToken)->getJson('/api/v1/orders')->assertOk()->assertJsonCount(1, 'data');
        $this->api($ownerToken)->getJson('/api/v1/orders')->assertOk()->assertJsonCount(2, 'data');
        $this->api($salesToken)->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.scope', 'own')->assertJsonPath('data.today_orders', 1);
    }
}
