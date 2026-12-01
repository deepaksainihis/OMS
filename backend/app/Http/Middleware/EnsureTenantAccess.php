<?php

namespace App\Http\Middleware;

use App\Services\Access\AccessDecision;
use App\Services\Access\TenantAccessService;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks protected business operations when the business is suspended,
 * unpaid or expired (after grace). Runs after ResolveTenant.
 *
 *  - API: 403 JSON with a stable error_code.
 *  - Portal: GET requests redirect to the read-only "Access restricted" page;
 *    other requests (Livewire actions, forms) get 403.
 */
class EnsureTenantAccess
{
    /** Business Portal routes that stay reachable while blocked. */
    private const ALWAYS_ALLOWED = [
        'filament.business.pages.access-blocked',
        'filament.business.auth.logout',
    ];

    public function __construct(private readonly TenantAccessService $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = TenantContext::tenant() ?? abort(403);

        $decision = $this->access->check($tenant);
        app()->instance(AccessDecision::class, $decision);

        if ($decision->allowed || $request->routeIs(self::ALWAYS_ALLOWED)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson() && ! $request->hasHeader('X-Livewire')) {
            return response()->json([
                'success' => false,
                'message' => $decision->message,
                'error_code' => $decision->code,
            ], 403);
        }

        if ($request->isMethod('GET') && ! $request->hasHeader('X-Livewire')) {
            return redirect()->route('filament.business.pages.access-blocked');
        }

        abort(403, $decision->message);
    }
}
