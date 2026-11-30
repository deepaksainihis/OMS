<?php

namespace App\Tenancy;

use App\Models\Tenant;
use App\Tenancy\Exceptions\CrossTenantWriteException;
use App\Tenancy\Exceptions\MissingTenantContextException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Apply to every tenant-owned model.
 *
 *  - Global TenantScope filters all reads (fail-closed).
 *  - On create, tenant_id is set from the TenantContext; a different
 *    tenant_id supplied by code/input is rejected.
 *  - tenant_id can never be changed after creation.
 *
 * In bypass (platform) mode, tenant_id must be set explicitly by trusted code.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $current = TenantContext::id();

            if ($current !== null && ! TenantContext::isBypassed()) {
                if ($model->getAttribute('tenant_id') !== null && (int) $model->getAttribute('tenant_id') !== $current) {
                    throw new CrossTenantWriteException($model::class);
                }

                $model->setAttribute('tenant_id', $current);

                return;
            }

            if ($model->getAttribute('tenant_id') === null && ! $model->allowsNullTenant()) {
                throw new MissingTenantContextException($model::class);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw new CrossTenantWriteException($model::class);
            }
        });
    }

    /** Override to allow platform-level rows (e.g. activity logs) with no tenant. */
    public function allowsNullTenant(): bool
    {
        return false;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
