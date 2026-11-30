<?php

namespace App\Http\Middleware;

use App\Models\PlatformUser;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Super Admin panel: after platform authentication, allow platform-wide
 * (cross-tenant) access. Tenant users can never reach this (separate guard).
 */
class EnterPlatformContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() instanceof PlatformUser) {
            abort(403);
        }

        TenantContext::enterPlatformMode();

        return $next($request);
    }
}
