<?php

namespace App\Filament\Business\Widgets;

use App\Enums\RecordStatus;
use App\Filament\Business\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LowStockWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected static ?string $heading = 'Low-stock products';

    protected int|string|array $columnSpan = 1;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('products.view');
    }

    public function table(Table $table): Table
    {
        $qty = fn ($state) => rtrim(rtrim((string) $state, '0'), '.');

        return $table
            ->query(fn () => Product::query()->where('status', RecordStatus::Active)->lowStock()->orderBy('stock'))
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('All products are sufficiently stocked')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->recordUrl(fn (Product $record) => ProductResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('name')->description(fn (Product $record) => $record->sku),
                TextColumn::make('stock')->label('In stock')->badge()->color('danger')
                    ->formatStateUsing(fn ($state, Product $record) => $qty($state).' '.$record->unit),
                TextColumn::make('minimum_stock')->label('Alert at')->formatStateUsing($qty),
            ])
            ->recordActions([ProductResource::adjustStockAction()]);
    }
}
