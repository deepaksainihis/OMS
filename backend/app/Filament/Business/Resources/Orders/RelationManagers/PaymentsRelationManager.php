<?php

namespace App\Filament\Business\Resources\Orders\RelationManagers;

use App\Filament\Business\Resources\Orders\OrderActions;
use App\Models\PaymentRecord;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payments & refunds';

    public function isReadOnly(): bool
    {
        return false; // only the cheque cleared / bounced actions; records are never edited
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('receiver'))
            ->defaultSort('id')
            ->paginated(false)
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime(),
                TextColumn::make('type')->badge(),
                TextColumn::make('payment_method')->label('Method')->badge()
                    ->formatStateUsing(fn ($state, PaymentRecord $record) => $state->getLabel().($record->online_channel ? ' · '.$record->online_channel->getLabel() : '')),
                TextColumn::make('reference')->placeholder('—')
                    ->description(fn (PaymentRecord $record) => $record->cheque_bank ? "{$record->cheque_bank} · ".$record->cheque_date?->format('d M Y') : null),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => Money::format($state, $this->getOwnerRecord()->currency_code))->weight('medium'),
                TextColumn::make('payment_status')->label('Status')->badge(),
                TextColumn::make('receiver.name')->label('By')->placeholder('—'),
                TextColumn::make('notes')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([OrderActions::settleCheque(true), OrderActions::settleCheque(false)]);
    }
}
