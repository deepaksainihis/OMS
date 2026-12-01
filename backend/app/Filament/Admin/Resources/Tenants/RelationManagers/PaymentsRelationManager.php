<?php

namespace App\Filament\Admin\Resources\Tenants\RelationManagers;

use App\Filament\Admin\Actions\AdminActions;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payments';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['recorder', 'approver']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('payment_date')->date(),
                TextColumn::make('amount')->money(fn ($record) => $record->currency_code),
                TextColumn::make('payment_method')->badge(),
                TextColumn::make('payment_reference')->label('Reference')->placeholder('—'),
                TextColumn::make('subscription_id')->label('Subscription')->prefix('#'),
                TextColumn::make('status')->badge(),
                TextColumn::make('recorder.name')->label('Recorded by')->placeholder('—'),
                TextColumn::make('approver.name')->label('Approved / rejected by')->placeholder('—'),
                TextColumn::make('rejection_reason')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->headerActions([AdminActions::recordPayment()->record(fn () => $this->getOwnerRecord())])
            ->recordActions([AdminActions::approvePayment(), AdminActions::rejectPayment()]);
    }
}
