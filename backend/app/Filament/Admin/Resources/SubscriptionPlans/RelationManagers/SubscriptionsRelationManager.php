<?php

namespace App\Filament\Admin\Resources\SubscriptionPlans\RelationManagers;

use App\Enums\SubscriptionStatus;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Businesses assigned to this plan. */
class SubscriptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'subscriptions';

    protected static ?string $title = 'Businesses on this plan';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('tenant'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('tenant.business_name')->label('Business')->searchable()
                    ->description(fn ($record) => $record->tenant?->business_code),
                TextColumn::make('billing_cycle')->badge(),
                TextColumn::make('start_date')->date()->placeholder('—'),
                TextColumn::make('end_date')->date()->placeholder('—'),
                TextColumn::make('status')->badge(),
            ])
            ->filters([SelectFilter::make('status')->options(SubscriptionStatus::class)]);
    }
}
