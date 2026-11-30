<?php

namespace App\Models;

use App\Tenancy\TenantScope;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Sanctum token model. The token owner is loaded BEFORE the tenant is known
 * (the tenant is resolved from the user afterwards), so the tokenable lookup
 * skips the tenant scope. Tokens themselves are opaque, hashed server-side.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    public function tokenable()
    {
        return $this->morphTo('tokenable')->withoutGlobalScope(TenantScope::class);
    }
}
