<?php

namespace App\Filament\Admin\Resources\Tenants\RelationManagers;

use App\Filament\Admin\Actions\AdminActions;
use App\Models\PlatformSetting;
use Filament\Actions\ActionGroup;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SubscriptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'subscriptions';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('#'),
                TextColumn::make('plan_snapshot.name')->label('Plan'),
                TextColumn::make('billing_cycle')->badge(),
                TextColumn::make('price')->money(fn ($record) => $record->currency_code),
                TextColumn::make('start_date')->date()->placeholder('—'),
                TextColumn::make('end_date')->date()->placeholder('—'),
                TextColumn::make('status')->badge(),
                TextColumn::make('approved_at')->dateTime()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->headerActions([AdminActions::changePlan()->record(fn () => $this->getOwnerRecord())])
            ->recordActions([
                ActionGroup::make([
                    AdminActions::recordPayment(),
                    AdminActions::extend(),
                    AdminActions::suspendSubscription(),
                    AdminActions::resumeSubscription(),
                    AdminActions::cancelSubscription(),
                ]),
            ]);
    }
}
