<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Optional extra protection for the Super Admin portal: when
 * OMS_ADMIN_ALLOWED_IPS is set (comma-separated IPs / CIDR ranges), /admin is
 * only reachable from those addresses. Empty = no restriction.
 */
class RestrictAdminByIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = array_filter(array_map('trim', explode(',', (string) config('oms.admin_allowed_ips'))));

        if ($allowed !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            abort(404); // don't reveal that the admin portal exists
        }

        return $next($request);
    }
}
