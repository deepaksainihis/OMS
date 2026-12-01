<?php

namespace App\Providers\Filament;

use App\Filament\Business\Pages\Auth\Login;
use App\Http\Middleware\EnsureTenantAccess;
use App\Http\Middleware\ResolveTenant;
use App\Services\Access\AccessDecision;
use App\Tenancy\TenantContext;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Business Owner Portal — /business, guard "web" (tenant users).
 * Tenant context comes from the logged-in user (ResolveTenant), never the URL.
 */
class BusinessPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('business')
            ->path('business')
            ->authGuard('web')
            ->login(Login::class)
            ->brandName(fn () => TenantContext::tenant()?->business_name ?? 'OMS · Business Portal')
            ->colors([
                'primary' => Color::Emerald,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->discoverResources(in: app_path('Filament/Business/Resources'), for: 'App\Filament\Business\Resources')
            ->discoverPages(in: app_path('Filament/Business/Pages'), for: 'App\Filament\Business\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Business/Widgets'), for: 'App\Filament\Business\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn () => config('oms.demo_mode') ? Blade::render('<x-filament::badge color="warning">DEMO</x-filament::badge>') : '')
            // Grace-period warning on every page while access is still allowed.
            ->renderHook(PanelsRenderHook::CONTENT_START, function (): string {
                $decision = app()->bound(AccessDecision::class) ? app(AccessDecision::class) : null;

                return $decision?->inGrace()
                    ? Blade::render('<div class="rounded-lg border border-warning-300 bg-warning-50 p-3 text-sm text-warning-800 dark:border-warning-500/40 dark:bg-warning-500/10 dark:text-warning-300"><strong>Renewal due:</strong> {{ $message }} ({{ $days }} day(s) left)</div>', ['message' => $decision->message, 'days' => $decision->graceDaysLeft()])
                    : '';
            })
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                ResolveTenant::class,
                EnsureTenantAccess::class,
            ], isPersistent: true);
    }
}
