<?php

namespace App\Filament\Business\Resources\Products\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Stock movement history (ledger) for one product. Read-only. */
class InventoryTransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'inventoryTransactions';

    protected static ?string $title = 'Stock movements';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('inventory.view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('creator'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime(),
                TextColumn::make('transaction_type')->label('Type')->badge(),
                TextColumn::make('quantity')->formatStateUsing(fn ($state) => ((float) $state > 0 ? '+' : '').rtrim(rtrim((string) $state, '0'), '.'))
                    ->color(fn ($state) => (float) $state < 0 ? 'danger' : 'success'),
                TextColumn::make('balance_after')->label('Balance')->formatStateUsing(fn ($state) => rtrim(rtrim((string) $state, '0'), '.')),
                TextColumn::make('remarks')->placeholder('—')->wrap(),
                TextColumn::make('creator.name')->label('By')->placeholder('System'),
            ]);
    }
}
