<?php

namespace App\Filament\Business\Resources\InventoryTransactions;

use App\Enums\InventoryTransactionType;
use App\Filament\Business\Resources\InventoryTransactions\Pages\ListInventoryTransactions;
use App\Filament\Business\Resources\Products\ProductResource;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\User;
use App\Services\PlanLimitService;
use App\Tenancy\TenantContext;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Inventory movement history (the append-only stock ledger). Read-only. */
class InventoryTransactionResource extends Resource
{
    protected static ?string $model = InventoryTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Stock movements';

    protected static ?string $modelLabel = 'stock movement';

    protected static ?string $slug = 'stock-movements';

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('inventory.view')
            && app(PlanLimitService::class)->hasFeature(TenantContext::tenant(), 'inventory');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $qty = fn ($state) => rtrim(rtrim((string) $state, '0'), '.');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'creator']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('product.name')->label('Product')->searchable()
                    ->description(fn (InventoryTransaction $record) => $record->product?->sku)
                    ->url(fn (InventoryTransaction $record) => ProductResource::getUrl('view', ['record' => $record->product_id])),
                TextColumn::make('transaction_type')->label('Type')->badge(),
                TextColumn::make('quantity')->formatStateUsing(fn ($state) => ((float) $state > 0 ? '+' : '').$qty($state))
                    ->color(fn ($state) => (float) $state < 0 ? 'danger' : 'success')->weight('medium'),
                TextColumn::make('balance_after')->label('Balance')->formatStateUsing($qty),
                TextColumn::make('remarks')->placeholder('—')->wrap()->searchable(),
                TextColumn::make('creator.name')->label('By')->placeholder('System'),
            ])
            ->filters([
                SelectFilter::make('product_id')->label('Product')->options(fn () => Product::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('transaction_type')->label('Type')->options(InventoryTransactionType::class)->multiple(),
                Filter::make('date')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListInventoryTransactions::route('/')];
    }
}
