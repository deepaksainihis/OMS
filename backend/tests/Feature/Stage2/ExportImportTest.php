<?php

namespace Tests\Feature\Stage2;

use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Exports\OrdersExport;
use App\Filament\Business\Resources\Orders\OrderResource;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Catalog\ProductImportService;
use App\Services\InventoryService;
use App\Services\Orders\OrderService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ExportImportTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->createTenant('EXP');
        $this->owner = $this->ownerOf($this->tenant);
    }

    private function sell(Tenant $tenant, User $by, string $sku, int $qty = 1): Order
    {
        return TenantContext::runAs($tenant, function () use ($by, $sku, $qty) {
            $product = Product::query()->firstOrCreate(['sku' => $sku], ['name' => "Item {$sku}", 'selling_price' => '50', 'status' => RecordStatus::Active]);
            if ((float) $product->stock < $qty) {
                app(InventoryService::class)->add($product, '100');
            }

            return app(OrderService::class)->place(['items' => [['product_id' => $product->id, 'quantity' => $qty]]], $by);
        });
    }

    /** Writes the export to a real .xlsx file and reads every sheet back. */
    private function readExport(OrdersExport $export): array
    {
        $file = tempnam(sys_get_temp_dir(), 'oms').'.xlsx';
        file_put_contents($file, Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));

        return Excel::toArray(new class implements \Maatwebsite\Excel\Concerns\ToArray
        {
            public function array(array $array): void {}
        }, $file);
    }

    public function test_order_export_has_two_sheets_with_only_this_business_orders(): void
    {
        $mine = $this->sell($this->tenant, $this->owner, 'A1', 2);
        $other = $this->createTenant('EXP2');
        $theirs = $this->sell($other, $this->ownerOf($other), 'B1');

        $sheets = TenantContext::runAs($this->tenant, fn () => $this->readExport(new OrdersExport(Order::query())));

        [$summary, $items] = $sheets;
        $this->assertSame(['Order number', 'Order date', 'Customer', 'Employee', 'Subtotal', 'Discount', 'Tax', 'Total', 'Payment status', 'Order status'], array_slice($summary[0], 0, 10));
        $this->assertSame(['Order number', 'Product', 'SKU', 'Quantity'], array_slice($items[0], 0, 4));

        $numbers = array_column(array_slice($summary, 1), 0);
        $this->assertSame([$mine->order_number], $numbers);
        $this->assertSame('Item A1', $items[1][1]);
        $this->assertEquals(2, $items[1][3]);
        $this->assertEquals(100, $summary[1][7]);
        $this->assertCount(1, array_slice($items, 1));                         // only this business's item row
        $this->assertNotContains('Item B1', array_column(array_slice($items, 1), 1)); // other business's product never appears
        $this->assertNotNull($theirs);
    }

    public function test_sales_employee_export_contains_only_their_own_orders(): void
    {
        $sales = TenantContext::runAs($this->tenant, function () {
            $u = User::query()->create(['name' => 'Ravi', 'username' => 'ravi', 'password' => 'x', 'status' => RecordStatus::Active]);
            $u->assignRole('sales_employee');

            return $u->refresh();
        });
        $own = $this->sell($this->tenant, $sales, 'S1');
        $this->sell($this->tenant, $this->owner, 'S1');

        $this->actingAs($sales, 'web');
        $sheets = TenantContext::runAs($this->tenant, fn () => $this->readExport(new OrdersExport(OrderResource::scopeVisibleOrders(Order::query()))));

        $this->assertSame([$own->order_number], array_column(array_slice($sheets[0], 1), 0));
    }

    private function csv(array $rows): string
    {
        $file = tempnam(sys_get_temp_dir(), 'imp').'.csv';
        $handle = fopen($file, 'w');
        fputcsv($handle, ['sku', 'name', 'category', 'unit', 'tax', 'hsn', 'purchase_price', 'selling_price', 'minimum_stock', 'opening_stock', 'barcodes', 'status', 'description']);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        fclose($handle);

        return $file;
    }

    private function enableImport(): void
    {
        TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $this->tenant->id)->update(['plan_snapshot->features->product_import' => true]));
    }

    public function test_import_creates_and_updates_by_sku_without_touching_existing_stock(): void
    {
        $this->enableImport();
        $existing = TenantContext::runAs($this->tenant, function () {
            $p = Product::query()->create(['sku' => 'OLD-1', 'name' => 'Old name', 'selling_price' => '10', 'status' => RecordStatus::Active]);
            app(InventoryService::class)->opening($p, '7');

            return $p;
        });

        $file = $this->csv([
            ['OLD-1', 'Updated name', 'Gadgets', 'pcs', '', '', '5', '12.50', '2', '999', '1111111111111', 'active', ''],
            ['NEW-1', 'Rice (loose)', 'Staples', 'kg', '', '', '40', '55', '10', '25.5', '2222222222222, 3333', 'active', 'Basmati'],
        ]);

        $result = TenantContext::runAs($this->tenant, fn () => app(ProductImportService::class)->import($file, $this->owner));
        $this->assertSame(['created' => 1, 'updated' => 1, 'errors' => []], $result);

        TenantContext::runAs($this->tenant, function () use ($existing) {
            $old = $existing->refresh();
            $this->assertSame('Updated name', $old->name);
            $this->assertSame('12.500', $old->selling_price);
            $this->assertSame('7.000', $old->stock); // import never changes stock of existing products

            $new = Product::query()->where('sku', 'NEW-1')->sole();
            $this->assertSame('25.500', $new->stock);
            $this->assertSame(['2222222222222', '3333'], $new->barcodes()->orderBy('id')->pluck('barcode')->all());
            $this->assertSame('Staples', $new->category->name);
            $this->assertSame(1, InventoryTransaction::query()->where('product_id', $new->id)->count());
            $this->assertTrue(ProductCategory::query()->where('name', 'Gadgets')->exists());
        });
    }

    public function test_any_invalid_row_aborts_the_whole_import_with_row_numbers(): void
    {
        $this->enableImport();

        $file = $this->csv([
            ['GOOD-1', 'Good product', '', 'pcs', '', '', '1', '10', '0', '5', '', 'active', ''],
            ['', 'No sku', '', 'pcs', '', '', '1', '10', '0', '0', '', 'active', ''],
            ['BAD-2', 'Bad unit', '', 'boxes', 'VAT 99%', '', '1', '-3', '0', '1.5', '', 'maybe', ''],
            ['GOOD-1', 'Duplicate', '', 'pcs', '', '', '1', '10', '0', '0', '', 'active', ''],
        ]);

        $result = TenantContext::runAs($this->tenant, fn () => app(ProductImportService::class)->import($file, $this->owner));

        $this->assertSame(0, $result['created']);
        $this->assertSame([3, 4, 5], array_keys($result['errors']));
        $this->assertStringContainsString('sku is required', $result['errors'][3]);
        $this->assertStringContainsString('unit must be one of', $result['errors'][4]);
        $this->assertStringContainsString('does not exist', $result['errors'][4]);
        $this->assertStringContainsString('appears twice', $result['errors'][5]);
        $this->assertSame(0, TenantContext::runAs($this->tenant, fn () => Product::query()->count()));
    }

    public function test_import_requires_the_plan_feature_and_respects_the_product_limit(): void
    {
        $file = $this->csv([['X-1', 'X', '', 'pcs', '', '', '1', '1', '0', '0', '', 'active', '']]);

        try {
            TenantContext::runAs($this->tenant, fn () => app(ProductImportService::class)->import($file, $this->owner));
            $this->fail('Import should require the plan feature');
        } catch (DomainException $e) {
            $this->assertSame('FEATURE_NOT_IN_PLAN', $e->errorCode);
        }

        $this->enableImport();
        TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $this->tenant->id)->update(['plan_snapshot->product_limit' => 1]));
        $two = $this->csv([
            ['X-1', 'X', '', 'pcs', '', '', '1', '1', '0', '0', '', 'active', ''],
            ['X-2', 'Y', '', 'pcs', '', '', '1', '1', '0', '0', '', 'active', ''],
        ]);

        $this->expectException(DomainException::class);
        TenantContext::runAs($this->tenant, fn () => app(ProductImportService::class)->import($two, $this->owner));
    }
}
