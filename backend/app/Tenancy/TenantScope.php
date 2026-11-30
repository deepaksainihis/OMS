<?php

namespace App\Tenancy;

use App\Tenancy\Exceptions\MissingTenantContextException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Adds `WHERE tenant_id = <current tenant>` to every query on a tenant model.
 * Fails closed: with no tenant and no explicit bypass, the query throws
 * instead of silently returning every tenant's rows.
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (TenantContext::isBypassed()) {
            return;
        }

        $tenantId = TenantContext::id();

        if ($tenantId === null) {
            throw new MissingTenantContextException($model::class);
        }

        $builder->where($model->qualifyColumn('tenant_id'), $tenantId);
    }
}
