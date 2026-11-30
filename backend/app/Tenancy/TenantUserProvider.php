<?php

namespace App\Tenancy;

use Illuminate\Auth\EloquentUserProvider;

/**
 * Auth user provider for tenant users.
 *
 * The session/token identifies the user BEFORE the tenant is known (the
 * tenant is resolved FROM the user afterwards by ResolveTenant), so user
 * lookups by id / remember token / credentials must skip the tenant scope.
 * Credential lookups always include tenant_id (resolved from the business
 * code), so identifiers stay unambiguous across businesses.
 */
class TenantUserProvider extends EloquentUserProvider
{
    protected function newModelQuery($model = null)
    {
        return parent::newModelQuery($model)->withoutGlobalScope(TenantScope::class);
    }
}
