<?php

namespace App\Filament\Business\Widgets;

use App\Enums\OrderStatus;
use App\Enums\RecordStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

/** Business dashboard KPIs. Sales = order totals net of returns, excluding cancelled orders. */
class BusinessStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('dashboard.view');
    }

    private function sales(Carbon $from): string
    {
        $query = Order::query()->whereNot('order_status', OrderStatus::Cancelled)->where('created_at', '>=', $from->copy()->utc());

        /** @var User $user */
        $user = auth()->user();
        if (! $user->can('orders.view_all')) {
            $query->where('created_by', $user->id);
        }

        return (string) ($query->selectRaw('COALESCE(SUM(total_amount - returned_total), 0) AS s')->value('s') ?? '0');
    }

    protected function getStats(): array
    {
        $tz = TenantContext::tenant()->timezone ?? \App\Models\PlatformSetting::get('platform_timezone', 'UTC');
        $now = now($tz);

        $products = Product::query()->where('status', RecordStatus::Active);
        $lowStock = (clone $products)->lowStock()->count();
        $ordersToday = Order::query()->whereNot('order_status', OrderStatus::Cancelled)->where('created_at', '>=', $now->copy()->startOfDay()->utc())->count();
        $stockValue = (string) ((clone $products)->selectRaw('COALESCE(SUM(stock * cost_price), 0) AS v')->value('v') ?? '0');

        return [
            Stat::make("Today's sales", Money::format($this->sales($now->copy()->startOfDay())))
                ->description($ordersToday.' order(s) today')->icon(Heroicon::OutlinedBanknotes)->color('success'),
            Stat::make('This month', Money::format($this->sales($now->copy()->startOfMonth())))
                ->description($now->format('F Y'))->icon(Heroicon::OutlinedCalendar),
            Stat::make('Total orders', Order::query()->whereNot('order_status', OrderStatus::Cancelled)->count())
                ->icon(Heroicon::OutlinedShoppingBag),
            Stat::make('Products', $products->count())
                ->description($lowStock.' low on stock')->color($lowStock > 0 ? 'danger' : 'gray')->icon(Heroicon::OutlinedCube),
            Stat::make('Customers', Customer::query()->where('is_walk_in', false)->count())->icon(Heroicon::OutlinedUsers),
            Stat::make('Employees', User::query()->where('is_guest', false)->where('status', RecordStatus::Active)->count())
                ->icon(Heroicon::OutlinedIdentification),
            Stat::make('Stock value (at cost)', Money::format($stockValue))->icon(Heroicon::OutlinedArchiveBox),
        ];
    }
}
