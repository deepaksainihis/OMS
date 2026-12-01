<?php

namespace App\Filament\Admin\Resources\SubscriptionPayments\Pages;

use App\Enums\SubscriptionPaymentStatus;
use App\Filament\Admin\Resources\SubscriptionPayments\SubscriptionPaymentResource;
use App\Models\SubscriptionPayment;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListSubscriptionPayments extends ListRecords
{
    protected static string $resource = SubscriptionPaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Record payment')];
    }

    public function getTabs(): array
    {
        return [
            'pending' => Tab::make('Pending approval')
                ->badge(fn () => SubscriptionPayment::query()->where('status', SubscriptionPaymentStatus::Pending)->count() ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', SubscriptionPaymentStatus::Pending)),
            'approved' => Tab::make('Approved')->modifyQueryUsing(fn (Builder $query) => $query->where('status', SubscriptionPaymentStatus::Approved)),
            'rejected' => Tab::make('Rejected')->modifyQueryUsing(fn (Builder $query) => $query->where('status', SubscriptionPaymentStatus::Rejected)),
            'all' => Tab::make('All'),
        ];
    }
}
