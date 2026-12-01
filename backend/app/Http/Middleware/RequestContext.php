<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request an ID that is added to all log lines and returned in
 * the X-Request-Id header, so a user-reported error can be traced in the logs.
 * (Tenant and user ids are added by ResolveTenant once known.)
 */
class RequestContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = (string) $request->headers->get('X-Request-Id', '');
        $id = preg_match('/^[A-Za-z0-9\-]{8,64}$/', $incoming) ? $incoming : (string) Str::uuid();

        Log::withContext(['request_id' => $id, 'ip' => $request->ip(), 'path' => $request->path()]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);

        return $response;
    }
}
