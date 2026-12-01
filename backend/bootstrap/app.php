<?php

use App\Exceptions\DomainException;
use App\Http\Api\ApiResponse;
use App\Http\Middleware\RequestContext;
use App\Http\Middleware\SecurityHeaders;
use App\Tenancy\Exceptions\CrossTenantWriteException;
use App\Tenancy\Exceptions\MissingTenantContextException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestContext::class);
        $middleware->append(SecurityHeaders::class);

        // Behind Nginx / a load balancer on the VPS: trust the proxy for HTTPS + client IP.
        $middleware->trustProxies(at: '127.0.0.1'); // Nginx on the same host; add a load balancer's IP here if one is used

        // Unauthenticated web requests go to the right portal's login page (API gets JSON 401).
        $middleware->redirectGuestsTo(fn (Request $request) => match (true) {
            $request->is('api/*') => null,
            $request->is('admin', 'admin/*') => route('filament.admin.auth.login'),
            default => route('filament.business.auth.login'),
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Business-rule outcomes (wrong password, insufficient stock …) are expected, already
        // shown to the user and audited in activity_logs; they are not application errors.
        $exceptions->dontReport(DomainException::class);

        // API: every error uses the standard envelope with a stable error_code.
        $api = fn (Request $request) => $request->is('api/*');

        $exceptions->render(fn (DomainException $e, Request $request) => $api($request)
            ? ApiResponse::error($e->getMessage(), $e->errorCode, $e->status) : null);

        $exceptions->render(fn (ValidationException $e, Request $request) => $api($request)
            ? ApiResponse::error($e->getMessage(), 'VALIDATION_FAILED', 422, $e->errors()) : null);

        $exceptions->render(fn (AuthenticationException $e, Request $request) => $api($request)
            ? ApiResponse::error('Your session has expired. Please sign in again.', 'UNAUTHENTICATED', 401) : null);

        $exceptions->render(fn (AuthorizationException $e, Request $request) => $api($request)
            ? ApiResponse::error('You are not allowed to do this.', 'FORBIDDEN', 403) : null);

        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $api($request)
            ? ApiResponse::error('Too many attempts. Please wait a minute and try again.', 'TOO_MANY_ATTEMPTS', 429) : null);

        // Unknown or other-tenant records are indistinguishable: 404.
        $exceptions->render(fn (NotFoundHttpException|ModelNotFoundException $e, Request $request) => $api($request)
            ? ApiResponse::error('Not found.', 'NOT_FOUND', 404) : null);

        // Tenancy guard violations are never explained to the client.
        $exceptions->render(fn (MissingTenantContextException|CrossTenantWriteException $e, Request $request) => $api($request)
            ? ApiResponse::error('Access denied.', 'FORBIDDEN', 403) : null);

        $exceptions->render(fn (HttpException $e, Request $request) => $api($request)
            ? ApiResponse::error($e->getMessage() ?: 'Request failed.', $e->getStatusCode() === 403 ? 'FORBIDDEN' : 'HTTP_ERROR', $e->getStatusCode()) : null);
    })->create();
