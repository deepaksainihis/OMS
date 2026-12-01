<?php

namespace App\Services;

use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Tenancy\TenantScope;

/**
 * Enforces plan limits from the ACTIVE subscription's plan snapshot
 * (never hard-coded; null = unlimited).
 *  - products  : active, non-deleted products
 *  - employees : active, non-deleted users excluding the owner and the guest account
 */
class PlanLimitService
{
    /** @return array{products:int, employees:int} */
    public function usage(Tenant $tenant): array
    {
        return [
            'products' => Product::query()->withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenant->id)->where('status', RecordStatus::Active)->count(),
            'employees' => User::query()->withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenant->id)->where('status', RecordStatus::Active)
                ->where('is_owner', false)->where('is_guest', false)->count(),
        ];
    }

    public function limit(Tenant $tenant, string $resource): ?int
    {
        $subscription = app(TenantAccessService::class)->effectiveSubscription($tenant);

        return $subscription?->limit($resource === 'products' ? 'product_limit' : 'employee_limit');
    }

    /** Throws PLAN_LIMIT_REACHED if adding $adding more would exceed the plan. */
    public function ensureCanAdd(Tenant $tenant, string $resource, int $adding = 1): void
    {
        $limit = $this->limit($tenant, $resource);

        if ($limit === null) {
            return;
        }

        $current = $this->usage($tenant)[$resource];

        if ($current + $adding > $limit) {
            throw new DomainException("Your plan allows {$limit} active {$resource}. Upgrade the plan or deactivate some {$resource}.", 'PLAN_LIMIT_REACHED', 403);
        }
    }

    public function hasFeature(Tenant $tenant, string $feature): bool
    {
        return (bool) app(TenantAccessService::class)->effectiveSubscription($tenant)?->hasFeature($feature);
    }
}
