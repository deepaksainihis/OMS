<?php

namespace App\Filament\Admin\Resources\Subscriptions\RelationManagers;

use App\Filament\Admin\Actions\AdminActions;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('payment_date')->date(),
                TextColumn::make('amount')->money(fn ($record) => $record->currency_code),
                TextColumn::make('payment_method')->badge(),
                TextColumn::make('payment_reference')->label('Reference')->placeholder('—'),
                TextColumn::make('status')->badge(),
                TextColumn::make('approved_at')->dateTime()->placeholder('—'),
            ])
            ->recordActions([AdminActions::approvePayment(), AdminActions::rejectPayment()]);
    }
}
