<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One TenantContext per request/job — state never leaks between requests.
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        Auth::provider('tenant-eloquent', fn ($app, array $config) => new TenantUserProvider($app['hash'], $config['model']));

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // App login: per device IP and per business code (slows PIN / password guessing).
        RateLimiter::for('api-login', fn (Request $request) => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            Limit::perMinute(20)->by('code:'.strtoupper((string) $request->input('business_code'))),
        ]);
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(180)->by('user:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Catch N+1 queries, silently discarded attributes and missing attributes during development.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
