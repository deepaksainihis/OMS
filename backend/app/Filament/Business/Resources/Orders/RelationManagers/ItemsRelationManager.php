<?php

namespace App\Filament\Business\Resources\Orders\RelationManagers;

use App\Models\OrderItem;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Item snapshots as sold (never re-priced). */
class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Items';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $money = fn (string $field, string $label) => TextColumn::make($field)->label($label)
            ->formatStateUsing(fn ($state) => Money::format($state, $this->getOwnerRecord()->currency_code));
        $qty = fn ($state) => rtrim(rtrim((string) $state, '0'), '.');

        return $table
            ->defaultSort('id')
            ->paginated(false)
            ->columns([
                TextColumn::make('product_name')->label('Product')->description(fn (OrderItem $record) => $record->sku.($record->hsn_code ? ' · HSN '.$record->hsn_code : '')),
                TextColumn::make('quantity')->formatStateUsing(fn ($state, OrderItem $record) => $qty($state).' '.$record->unit),
                $money('unit_price', 'Unit price'),
                TextColumn::make('discount_amount')->label('Item discount')
                    ->formatStateUsing(fn ($state, OrderItem $record) => (float) $state ? Money::format($state, $this->getOwnerRecord()->currency_code).($record->discount_type?->value === 'percentage' ? ' ('.$qty($record->discount_value).'%)' : '') : '—'),
                $money('order_discount_share', 'Order disc. share'),
                TextColumn::make('tax_amount')->label('Tax')
                    ->formatStateUsing(fn ($state, OrderItem $record) => Money::format($state, $this->getOwnerRecord()->currency_code).($record->tax_name ? " · {$record->tax_name}" : '')),
                $money('line_total', 'Line total')->weight('medium'),
                TextColumn::make('returned_quantity')->label('Returned')->formatStateUsing(fn ($state) => (float) $state ? $qty($state) : '—'),
            ]);
    }
}
