<?php

namespace App\Filament\Business\Resources\Orders\RelationManagers;

use App\Models\SalesReturn;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ReturnsRelationManager extends RelationManager
{
    protected static string $relationship = 'returns';

    protected static ?string $title = 'Returns';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['items.orderItem']))
            ->defaultSort('id')
            ->paginated(false)
            ->emptyStateHeading('No returns')
            ->columns([
                TextColumn::make('return_number')->label('Return #')->weight('medium'),
                TextColumn::make('created_at')->label('When')->dateTime(),
                TextColumn::make('returned_items')->label('Items')->wrap()
                    ->state(fn (SalesReturn $record) => $record->items->map(fn ($i) => rtrim(rtrim((string) $i->quantity, '0'), '.').' × '.$i->orderItem->product_name.($i->restock ? '' : ' (not restocked)'))->implode(', ')),
                TextColumn::make('refund_total')->label('Value')->formatStateUsing(fn ($state) => Money::format($state, $this->getOwnerRecord()->currency_code)),
                TextColumn::make('reason')->placeholder('—')->wrap(),
            ]);
    }
}
