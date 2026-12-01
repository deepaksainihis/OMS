<?php

namespace App\Filament\Admin\Resources\Subscriptions\Pages;

use App\Enums\SubscriptionStatus;
use App\Filament\Admin\Resources\Subscriptions\SubscriptionResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListSubscriptions extends ListRecords
{
    protected static string $resource = SubscriptionResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'live' => Tab::make('Active & grace')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Grace])),
            'pending' => Tab::make('Pending payment')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', SubscriptionStatus::PendingPayment)),
            'expiring' => Tab::make('Expiring in 15 days')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', SubscriptionStatus::Active)->whereBetween('end_date', [now(), now()->addDays(15)])),
            'expired' => Tab::make('Expired')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', SubscriptionStatus::Expired)),
        ];
    }
}
