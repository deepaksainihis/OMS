<?php

namespace Tests\Feature\Stage2;

use App\Enums\RecordStatus;
use App\Models\Product;
use App\Models\TaxRate;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Orders\OrderService;
use App\Services\Orders\ReturnService;
use App\Services\Reports\SalesReportService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_report_nets_returns_excludes_cancelled_and_is_tenant_specific(): void
    {
        $tenant = $this->createTenant('REP', overrides: ['tax_mode' => 'gst_india', 'state' => 'Maharashtra']);
        $owner = $this->ownerOf($tenant);
        $other = $this->createTenant('REP2');

        TenantContext::runAs($tenant, function () use ($owner) {
            $gst18 = TaxRate::query()->where('name', 'GST 18%')->value('id');
            $gst5 = TaxRate::query()->where('name', 'GST 5%')->value('id');
            $a = Product::query()->create(['sku' => 'A', 'name' => 'Alpha', 'selling_price' => '100', 'tax_rate_id' => $gst18, 'status' => RecordStatus::Active]);
            $b = Product::query()->create(['sku' => 'B', 'name' => 'Beta', 'selling_price' => '200', 'tax_rate_id' => $gst5, 'status' => RecordStatus::Active]);
            app(InventoryService::class)->opening($a, '50');
            app(InventoryService::class)->opening($b, '50');
            $orders = app(OrderService::class);

            // 2 × 100 @18% = 236 (paid cash)
            $first = $orders->place(['items' => [['product_id' => $a->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => '236']]], $owner);
            // 1 × 200 @5% = 210 (unpaid)
            $orders->place(['items' => [['product_id' => $b->id, 'quantity' => 1]]], $owner);
            // cancelled order — excluded from sales
            $orders->cancel($orders->place(['items' => [['product_id' => $b->id, 'quantity' => 3]]], $owner), $owner, 'test');
            // return 1 unit of the first order (118 incl. tax), refunded in cash
            app(ReturnService::class)->create($first, [['order_item_id' => $first->items->first()->id, 'quantity' => 1]], $owner, null, ['method' => 'cash']);
        });

        TenantContext::runAs($other, function () use ($other) {
            $p = Product::query()->create(['sku' => 'Z', 'name' => 'Other', 'selling_price' => '9999', 'status' => RecordStatus::Active]);
            app(InventoryService::class)->opening($p, '5');
            app(OrderService::class)->place(['items' => [['product_id' => $p->id, 'quantity' => 1]]], $this->ownerOf($other));
        });

        $report = TenantContext::runAs($tenant, fn () => app(SalesReportService::class)->build(CarbonImmutable::now()->subDay(), CarbonImmutable::now()));
        $s = $report['summary'];

        $this->assertEquals(2, $s['orders']);
        $this->assertEquals(1, $s['cancelled']);
        $this->assertEquals(446, $s['gross']);          // 236 + 210
        $this->assertEquals(118, $s['returns']);
        $this->assertEquals(328, $s['net']);
        $this->assertEquals(118, $s['collected']);      // 236 paid − 118 refunded
        $this->assertEquals(210, $s['outstanding']);

        $tax = collect($report['tax'])->keyBy(fn ($t) => (string) (float) $t['tax_rate']);
        $this->assertEquals(200, $tax['18']['taxable']);
        $this->assertEquals(18, $tax['18']['cgst']);
        $this->assertEquals(10, $tax['5']['tax']);

        $products = collect($report['by_product'])->keyBy('sku');
        $this->assertEquals(1, $products['A']['quantity']); // 2 sold − 1 returned
        $this->assertFalse($products->has('Z'));             // other business never appears

        $this->assertSame(['cash'], collect($report['payments'])->pluck('payment_method')->map(fn ($m) => $m instanceof \BackedEnum ? $m->value : $m)->unique()->values()->all());
    }

    public function test_reports_page_requires_permission(): void
    {
        $tenant = $this->createTenant('REP3');
        $sales = TenantContext::runAs($tenant, function () {
            $u = User::query()->create(['name' => 'S', 'username' => 's1', 'password' => 'x', 'status' => RecordStatus::Active]);
            $u->assignRole('sales_employee');

            return $u->refresh();
        });

        $this->actingAs($this->ownerOf($tenant), 'web')->get('/business/reports')->assertOk()->assertSee('Net sales');
        $this->flushSession(); // new user, new session (AuthenticateSession guards against switching)
        $this->actingAs($sales, 'web')->get('/business/reports')->assertForbidden();
    }
}
