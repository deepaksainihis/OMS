<?php

namespace Tests\Feature\Stage2;

use App\Enums\RecordStatus;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Services\InventoryService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

/**
 * Real concurrency (spec §9 "prevent overselling", §13 "concurrent order
 * attempts"): several separate PHP processes try to buy the same product at
 * the same instant. Data must be committed so other processes can see it,
 * hence DatabaseMigrations instead of RefreshDatabase.
 */
class ConcurrentOrderTest extends TestCase
{
    use CreatesTenants, DatabaseMigrations;

    public function test_simultaneous_orders_never_oversell(): void
    {
        $tenant = $this->createTenant('RACE');
        $owner = $this->ownerOf($tenant);
        $product = TenantContext::runAs($tenant, function () {
            $p = Product::query()->create(['sku' => 'LAST', 'name' => 'Limited item', 'selling_price' => '10', 'status' => RecordStatus::Active]);
            app(InventoryService::class)->opening($p, '3');

            return $p;
        });

        $workers = 6;
        $startAt = microtime(true) + 4; // give every process time to boot
        $script = base_path('tests/Support/place_order_worker.php');
        $processes = [];

        for ($i = 0; $i < $workers; $i++) {
            $cmd = [PHP_BINARY, $script, (string) $tenant->id, (string) $owner->id, (string) $product->id, '1', (string) $startAt];
            $processes[] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
        }

        $results = [];
        foreach ($processes as $i => $process) {
            $out = stream_get_contents($pipes[$i][1]);
            $err = stream_get_contents($pipes[$i][2]);
            proc_close($process);
            $results[] = json_decode(trim((string) $out), true) ?? ['ok' => false, 'code' => 'CRASH', 'message' => $err ?: $out];
        }

        $succeeded = array_values(array_filter($results, fn ($r) => $r['ok']));
        $rejected = array_values(array_filter($results, fn ($r) => ! $r['ok']));

        $this->assertCount(3, $succeeded, 'Exactly the available stock must be sold: '.json_encode($results));
        $this->assertSame(['INSUFFICIENT_STOCK'], array_values(array_unique(array_column($rejected, 'code'))), json_encode($results));
        $this->assertCount(3, array_unique(array_column($succeeded, 'order')), 'Order numbers must be unique');

        TenantContext::runAs($tenant, function () use ($product) {
            $this->assertSame('0.000', $product->refresh()->stock);
            $this->assertEquals(0, (float) InventoryTransaction::query()->where('product_id', $product->id)->sum('quantity'));
            $this->assertSame(3, Order::query()->count());
        });
    }
}
