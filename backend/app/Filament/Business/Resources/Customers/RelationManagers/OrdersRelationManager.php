<?php

namespace App\Filament\Business\Resources\Customers\RelationManagers;

use App\Filament\Business\Resources\Orders\OrderResource;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Customer order history. */
class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    protected static ?string $title = 'Order history';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return OrderResource::canViewAny();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => OrderResource::scopeVisibleOrders($query))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('order_number')->searchable(),
                TextColumn::make('created_at')->label('Date')->dateTime(),
                TextColumn::make('total_amount')->label('Total')->formatStateUsing(fn ($state, $record) => Money::format($state, $record->currency_code)),
                TextColumn::make('payment_status')->badge(),
                TextColumn::make('order_status')->label('Status')->badge(),
            ])
            ->recordActions([ViewAction::make()->url(fn ($record) => OrderResource::getUrl('view', ['record' => $record]))]);
    }
}
