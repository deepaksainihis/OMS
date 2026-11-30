<?php

namespace Tests\Feature\Tenancy;

use App\Enums\RecordStatus;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Tenancy\Exceptions\CrossTenantWriteException;
use App\Tenancy\Exceptions\MissingTenantContextException;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class TenantScopeTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private function product(string $sku): Product
    {
        return Product::query()->create(['sku' => $sku, 'name' => $sku, 'selling_price' => '10', 'status' => RecordStatus::Active]);
    }

    public function test_queries_fail_closed_without_tenant_context(): void
    {
        $this->expectException(MissingTenantContextException::class);

        Product::query()->get();
    }

    public function test_each_tenant_sees_only_its_own_rows(): void
    {
        $a = $this->createTenant('AAA');
        $b = $this->createTenant('BBB');

        TenantContext::runAs($a, fn () => $this->product('A-1'));
        TenantContext::runAs($b, fn () => $this->product('B-1'));

        TenantContext::runAs($a, function () {
            $this->assertSame(['A-1'], Product::query()->pluck('sku')->all());
        });
        TenantContext::runAs($b, function () {
            $this->assertSame(['B-1'], Product::query()->pluck('sku')->all());
        });
    }

    public function test_other_tenants_record_cannot_be_found_by_id(): void
    {
        $a = $this->createTenant('AAA');
        $b = $this->createTenant('BBB');

        $productB = TenantContext::runAs($b, fn () => $this->product('B-1'));

        TenantContext::runAs($a, function () use ($productB) {
            $this->assertNull(Product::query()->find($productB->id));
            $this->assertSame(0, Product::query()->whereKey($productB->id)->update(['name' => 'hacked']));
            $this->assertSame(0, Product::query()->whereKey($productB->id)->delete());
        });

        TenantContext::runAs($b, fn () => $this->assertSame('B-1', Product::query()->find($productB->id)->name));
    }

    public function test_tenant_id_is_stamped_from_context_on_create(): void
    {
        $a = $this->createTenant('AAA');

        $product = TenantContext::runAs($a, fn () => $this->product('A-1'));

        $this->assertSame($a->id, $product->tenant_id);
    }

    public function test_client_supplied_tenant_id_cannot_be_mass_assigned(): void
    {
        $a = $this->createTenant('AAA');
        $b = $this->createTenant('BBB');

        $this->expectException(MassAssignmentException::class);

        TenantContext::runAs($a, fn () => Product::query()->create([
            'tenant_id' => $b->id, 'sku' => 'X', 'name' => 'X', 'selling_price' => '1',
        ]));
    }

    public function test_writing_into_another_tenant_is_blocked(): void
    {
        $a = $this->createTenant('AAA');
        $b = $this->createTenant('BBB');

        $this->expectException(CrossTenantWriteException::class);

        TenantContext::runAs($a, function () use ($b) {
            $product = new Product(['sku' => 'X', 'name' => 'X', 'selling_price' => '1']);
            $product->forceFill(['tenant_id' => $b->id])->save();
        });
    }

    public function test_tenant_id_cannot_be_changed_after_creation(): void
    {
        $a = $this->createTenant('AAA');
        $b = $this->createTenant('BBB');
        $product = TenantContext::runAs($a, fn () => $this->product('A-1'));

        $this->expectException(CrossTenantWriteException::class);

        TenantContext::bypass(fn () => $product->forceFill(['tenant_id' => $b->id])->save());
    }

    public function test_bypass_sees_all_tenants_and_run_as_restores_scoping(): void
    {
        $a = $this->createTenant('AAA');
        $b = $this->createTenant('BBB');
        TenantContext::runAs($a, fn () => $this->product('A-1'));
        TenantContext::runAs($b, fn () => $this->product('B-1'));

        TenantContext::bypass(function () use ($a) {
            $this->assertSame(2, Product::query()->count());
            TenantContext::runAs($a, fn () => $this->assertSame(1, Product::query()->count()));
            $this->assertSame(2, Product::query()->count());
        });

        // Context is fully restored afterwards → fail closed again.
        $this->expectException(MissingTenantContextException::class);
        Product::query()->count();
    }

    public function test_identifiers_are_unique_per_tenant_only(): void
    {
        $a = $this->createTenant('AAA');
        $b = $this->createTenant('BBB');

        // Both businesses already have a user called "owner" — allowed.
        $this->assertSame(2, TenantContext::bypass(fn () => User::query()->where('username', 'owner')->count()));

        $this->expectException(UniqueConstraintViolationException::class);
        TenantContext::runAs($a, fn () => User::query()->create(['name' => 'Dup', 'username' => 'owner', 'password' => 'x']));
    }

    public function test_relations_respect_tenant_scope(): void
    {
        $a = $this->createTenant('AAA');
        $b = $this->createTenant('BBB');

        // Each tenant has exactly one (walk-in) customer from provisioning.
        TenantContext::runAs($a, fn () => $this->assertSame(1, Customer::query()->count()));
        TenantContext::runAs($b, fn () => $this->assertTrue(Customer::query()->first()->is_walk_in));
    }
}
