<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\SubscriptionPaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

class PlatformStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $currency = (string) PlatformSetting::get('platform_currency', 'INR');
        $tz = (string) PlatformSetting::get('platform_timezone', 'UTC');
        $now = now($tz);

        $tenants = Tenant::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $subscriptions = Subscription::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $pending = SubscriptionPayment::query()->where('status', SubscriptionPaymentStatus::Pending);

        $revenue = fn ($from, $to) => (string) SubscriptionPayment::query()
            ->where('status', SubscriptionPaymentStatus::Approved)
            ->where('currency_code', $currency)
            ->whereBetween('approved_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->sum('amount');

        $money = fn (string $amount) => Number::currency((float) $amount, $currency, 'en_IN');

        return [
            Stat::make('Total businesses', $tenants->sum())
                ->description(($tenants[TenantStatus::Active->value] ?? 0).' active · '.($tenants[TenantStatus::Pending->value] ?? 0).' pending activation')
                ->icon(Heroicon::OutlinedBuildingStorefront),
            Stat::make('Suspended businesses', $tenants[TenantStatus::Suspended->value] ?? 0)
                ->color(($tenants[TenantStatus::Suspended->value] ?? 0) > 0 ? 'danger' : 'gray')
                ->icon(Heroicon::OutlinedLockClosed),
            Stat::make('Pending payments', (clone $pending)->count())
                ->description($money((string) (clone $pending)->sum('amount')).' awaiting approval')
                ->color('warning')
                ->icon(Heroicon::OutlinedClock),
            Stat::make('Active subscriptions', ($subscriptions[SubscriptionStatus::Active->value] ?? 0) + ($subscriptions[SubscriptionStatus::Grace->value] ?? 0))
                ->description(($subscriptions[SubscriptionStatus::Grace->value] ?? 0).' in grace period · '.($subscriptions[SubscriptionStatus::Scheduled->value] ?? 0).' scheduled')
                ->color('success')
                ->icon(Heroicon::OutlinedCheckBadge),
            Stat::make('Expired subscriptions', $subscriptions[SubscriptionStatus::Expired->value] ?? 0)
                ->color('danger')
                ->icon(Heroicon::OutlinedExclamationTriangle),
            Stat::make('Revenue this month', $money($revenue($now->copy()->startOfMonth(), $now->copy()->endOfMonth())))
                ->description($now->format('F Y').' · approved payments')
                ->icon(Heroicon::OutlinedBanknotes),
            Stat::make('Revenue this year', $money($revenue($now->copy()->startOfYear(), $now->copy()->endOfYear())))
                ->description($now->format('Y').' · approved payments')
                ->icon(Heroicon::OutlinedChartBar),
        ];
    }
}
