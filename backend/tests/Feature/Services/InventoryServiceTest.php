<?php

namespace Tests\Feature\Services;

use App\Enums\InventoryTransactionType;
use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\Tenant;
use App\Services\InventoryService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $tenant;

    private InventoryService $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->createTenant('INV');
        $this->inventory = app(InventoryService::class);
        TenantContext::set($this->tenant);
    }

    private function product(string $unit = 'pcs'): Product
    {
        return Product::query()->create(['sku' => 'P-'.$unit, 'name' => "Item {$unit}", 'unit' => $unit, 'selling_price' => '10', 'status' => RecordStatus::Active]);
    }

    public function test_movements_update_cached_stock_and_append_ledger(): void
    {
        $product = $this->product();

        $this->inventory->opening($product, '10');
        $this->inventory->add($product, '5', 'Supplier delivery');
        $txn = $this->inventory->deduct($product, '3', 'Damaged');

        $this->assertSame('12.000', $product->fresh()->stock);
        $this->assertSame('12.000', $txn->balance_after);
        $this->assertSame('-3.000', $txn->quantity);
        $this->assertSame(3, InventoryTransaction::query()->count());
        $this->assertTrue($this->inventory->ledgerBalance($product)->isEqualTo('12'));
    }

    public function test_stock_can_never_go_negative(): void
    {
        $product = $this->product();
        $this->inventory->opening($product, '2');

        try {
            $this->inventory->deduct($product, '3');
            $this->fail('Expected insufficient stock.');
        } catch (DomainException $e) {
            $this->assertSame('INSUFFICIENT_STOCK', $e->errorCode);
        }

        $this->assertSame('2.000', $product->fresh()->stock);
        $this->assertSame(1, InventoryTransaction::query()->count());
    }

    public function test_decimal_quantities_allowed_only_for_decimal_units(): void
    {
        $loose = $this->product('kg');
        $this->inventory->opening($loose, '12.750');
        $this->inventory->deduct($loose, '0.250');
        $this->assertSame('12.500', $loose->fresh()->stock);

        $this->expectException(DomainException::class);
        $this->inventory->opening($this->product('pcs'), '1.5');
    }

    public function test_type_and_sign_must_match(): void
    {
        $this->expectException(DomainException::class);
        $this->inventory->record($this->product(), InventoryTransactionType::Addition, '-1');
    }

    public function test_adjust_to_counted_quantity_records_difference(): void
    {
        $product = $this->product();
        $this->inventory->opening($product, '10');

        $txn = $this->inventory->adjustTo($product, '7', 'Physical count');

        $this->assertSame(InventoryTransactionType::Adjustment, $txn->transaction_type);
        $this->assertSame('-3.000', $txn->quantity);
        $this->assertSame('7.000', $product->fresh()->stock);
        $this->assertNull($this->inventory->adjustTo($product, '7', 'No change'));
    }

    public function test_ledger_is_append_only(): void
    {
        $product = $this->product();
        $txn = $this->inventory->opening($product, '10');

        $this->expectException(LogicException::class);
        $txn->forceFill(['remarks' => 'edited'])->save();
    }
}
