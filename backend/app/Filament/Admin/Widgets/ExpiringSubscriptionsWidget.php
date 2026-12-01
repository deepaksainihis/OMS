<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\SubscriptionStatus;
use App\Filament\Admin\Actions\AdminActions;
use App\Models\Subscription;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Subscriptions ending within 15 days, or already in their grace period. */
class ExpiringSubscriptionsWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected static ?string $heading = 'Renewals due (next 15 days & grace)';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Subscription::query()->with('tenant')
                ->where(fn ($q) => $q
                    ->where(fn ($q) => $q->where('status', SubscriptionStatus::Active)->where('end_date', '<=', now()->addDays(15)))
                    ->orWhere('status', SubscriptionStatus::Grace)))
            ->defaultSort('end_date')
            ->emptyStateHeading('No renewals due')
            ->columns([
                TextColumn::make('tenant.business_name')->label('Business')->description(fn ($record) => $record->tenant?->mobile),
                TextColumn::make('plan_snapshot.name')->label('Plan'),
                TextColumn::make('end_date')->label('Ends')->date()
                    ->description(fn (Subscription $record) => $record->end_date->diffForHumans(['parts' => 1])),
                TextColumn::make('status')->badge(),
            ])
            ->recordActions([AdminActions::changePlan()->label('Renew'), AdminActions::extend()]);
    }
}
