<?php

namespace Tests\Feature\Stage2;

use App\Enums\RecordStatus;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\TaxRate;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Orders\InvoiceService;
use App\Services\Orders\OrderService;
use App\Support\AmountInWords;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->tenant = $this->createTenant('INVC', overrides: ['tax_mode' => 'gst_india', 'state' => 'Maharashtra', 'tax_id' => '27AAAAA0000A1Z5']);
        $this->owner = $this->ownerOf($this->tenant);
    }

    private function order(?Tenant $tenant = null, ?User $by = null, string $price = '1000'): Order
    {
        $tenant ??= $this->tenant;
        $by ??= $this->ownerOf($tenant);

        return TenantContext::runAs($tenant, function () use ($by, $price) {
            $product = Product::query()->create([
                'sku' => 'SKU-'.uniqid(), 'name' => 'Smart Watch', 'selling_price' => $price, 'status' => RecordStatus::Active,
                'tax_rate_id' => TaxRate::query()->where('name', 'GST 18%')->value('id'),
            ]);
            app(InventoryService::class)->opening($product, '10');

            return app(OrderService::class)->place(['items' => [['product_id' => $product->id, 'quantity' => 2]]], $by);
        });
    }

    public function test_an_invoice_is_issued_with_its_own_number_when_the_order_is_placed(): void
    {
        $order = $this->order();

        $invoice = TenantContext::runAs($this->tenant, fn () => Invoice::query()->where('order_id', $order->id)->sole());
        $this->assertMatchesRegularExpression('/^INV-\d{4}-000001$/', $invoice->invoice_number);
        $this->assertSame('Business INVC', $invoice->business_snapshot['name']);
        $this->assertSame('27AAAAA0000A1Z5', $invoice->business_snapshot['tax_id']);
    }

    public function test_pdf_downloads_for_the_owner_in_portal_and_api(): void
    {
        $order = $this->order();

        $portal = $this->actingAs($this->owner, 'web')->get("/business/orders/{$order->id}/invoice");
        $portal->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $portal->streamedContent());

        $token = $this->postJson('/api/v1/auth/login', ['business_code' => 'INVC', 'login' => 'owner', 'password' => 'secret-pass', 'device_name' => 't'])->json('data.token');
        $this->app['auth']->forgetGuards();
        $api = $this->withHeader('Authorization', "Bearer {$token}")->get("/api/v1/orders/{$order->id}/invoice?download=1");
        $api->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment', $api->headers->get('Content-Disposition'));
    }

    public function test_another_business_or_an_unrelated_employee_cannot_get_the_invoice(): void
    {
        $order = $this->order();

        $other = $this->createTenant('OTHERINV');
        $this->actingAs($this->ownerOf($other), 'web')->get("/business/orders/{$order->id}/invoice")->assertNotFound();

        // A sales employee (orders.view_own) cannot fetch the owner's order invoice.
        $sales = TenantContext::runAs($this->tenant, function () {
            $u = User::query()->create(['name' => 'Priya', 'username' => 'priya', 'password' => 'x', 'status' => RecordStatus::Active]);
            $u->assignRole('sales_employee');

            return $u->refresh();
        });
        $this->actingAs($sales, 'web')->get("/business/orders/{$order->id}/invoice")->assertNotFound();
    }

    public function test_historical_invoice_is_unchanged_by_later_product_and_business_edits(): void
    {
        $order = $this->order(price: '1000');

        TenantContext::runAs($this->tenant, function () {
            Product::query()->update(['selling_price' => '1500', 'name' => 'Renamed Watch']);
        });
        $this->tenant->forceFill(['business_name' => 'New Name Pvt Ltd', 'tax_id' => 'CHANGED'])->save();

        $html = TenantContext::runAs($this->tenant->refresh(), fn () => app(InvoiceService::class)->html($order->refresh()));

        $this->assertStringContainsString('Business INVC', $html);
        $this->assertStringNotContainsString('New Name Pvt Ltd', $html);
        $this->assertStringContainsString('Smart Watch', $html);
        $this->assertStringNotContainsString('Renamed Watch', $html);
        $this->assertStringContainsString('1,000.00', $html);   // original unit price
        $this->assertStringContainsString('2,360.00', $html);   // 2 × 1000 + 18% GST
        $this->assertStringContainsString('CGST', $html);
        $this->assertStringContainsString('Rupees Two Thousand Three Hundred Sixty Only', $html);
    }

    public function test_plan_without_invoice_feature_issues_no_invoice(): void
    {
        TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $this->tenant->id)->update(['plan_snapshot->features->invoice' => false]));

        $order = $this->order();

        $this->assertSame(0, TenantContext::runAs($this->tenant, fn () => Invoice::query()->count()));
        $this->actingAs($this->owner, 'web')->get("/business/orders/{$order->id}/invoice")->assertForbidden();
    }

    public function test_amount_in_words(): void
    {
        $this->assertSame('Rupees Twelve Lakh Thirty Four Thousand Five Hundred Sixty Seven and Fifty Paise Only', AmountInWords::format('1234567.50', 'INR', 2));
        $this->assertSame('Dollars One Million Two Hundred Thirty Four Thousand Five Hundred Sixty Seven Only', AmountInWords::format('1234567', 'USD', 2));
        $this->assertSame('Dinars Zero and Three Hundred Seventy Five Fils Only', AmountInWords::format('0.375', 'KWD', 3));
    }
}
