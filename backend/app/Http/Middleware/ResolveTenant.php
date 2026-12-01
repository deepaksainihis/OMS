<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Establishes the tenant context for an authenticated tenant user
 * (Business Portal + REST API). Runs AFTER authentication.
 *
 * The tenant is read from the user's own database record. Any tenant_id
 * sent by the client (body, query, header) is ignored.
 */
class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403, 'Tenant user required.');
        }

        $tenant = Tenant::query()->find($user->tenant_id);

        if ($tenant === null) {
            abort(403, 'Business not found.');
        }

        if (! $user->isActive()) {
            abort(403, 'Your account is inactive.');
        }

        TenantContext::set($tenant);
        \Illuminate\Support\Facades\Log::withContext(['tenant_id' => $tenant->id, 'user_id' => $user->id]);

        return $next($request);
    }
}
