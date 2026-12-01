<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Models\PlatformUser;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;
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

        // Production: every generated URL is https:// (Nginx terminates SSL).
        if (config('oms.force_https')) {
            URL::forceScheme('https');
        }

        // Password policy for new / reset passwords (stricter in production).
        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->numbers()
            : Password::min(8));

        $this->registerAuthAudit();
    }

    /**
     * Audit trail for portal sign-ins (successful, failed, sign-out).
     * Passwords are never logged; for failed attempts only the identifier and IP.
     */
    private function registerAuthAudit(): void
    {
        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User || $event->user instanceof PlatformUser) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
                app(ActivityLogger::class)->log("auth.login.{$event->guard}", null, [], $event->user->tenant_id ?? null, $event->user);
            }
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user instanceof User || $event->user instanceof PlatformUser) {
                app(ActivityLogger::class)->log("auth.logout.{$event->guard}", null, [], $event->user->tenant_id ?? null, $event->user);
            }
        });

        Event::listen(Failed::class, function (Failed $event): void {
            $identifier = collect($event->credentials)->only(['email', 'username', 'login'])->filter(fn ($v) => is_string($v))->first();
            Log::warning('Failed sign-in', ['guard' => $event->guard, 'identifier' => $identifier]);
            app(ActivityLogger::class)->log("auth.failed.{$event->guard}", null, ['identifier' => $identifier], $event->user?->tenant_id ?? null, null);
        });
    }
}
