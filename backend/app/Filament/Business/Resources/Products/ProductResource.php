<?php

namespace App\Filament\Business\Resources\Products;

use App\Enums\BarcodeType;
use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Filament\Business\Concerns\AuthorizesWithPermissions;
use App\Filament\Business\Resources\Products\Pages\CreateProduct;
use App\Filament\Business\Resources\Products\Pages\EditProduct;
use App\Filament\Business\Resources\Products\Pages\ListProducts;
use App\Filament\Business\Resources\Products\Pages\ViewProduct;
use App\Filament\Business\Resources\Products\RelationManagers\InventoryTransactionsRelationManager;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductCategory;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\PlanLimitService;
use App\Support\Money;
use App\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class ProductResource extends Resource
{
    use AuthorizesWithPermissions;

    protected static array $permissions = [
        'viewAny' => 'products.view',
        'create' => 'products.create',
        'update' => 'products.update',
    ];

    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'sku', 'barcodes.barcode'];
    }

    private static function tenantUnique(): \Closure
    {
        return fn (Unique $rule) => $rule->where('tenant_id', TenantContext::id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Product')->columns(3)->schema([
                TextInput::make('name')->required()->maxLength(255)->columnSpan(2),
                TextInput::make('sku')->label('SKU')->required()->maxLength(64)
                    ->unique(ignoreRecord: true, modifyRuleUsing: self::tenantUnique()),
                Select::make('category_id')->label('Category')
                    ->options(fn () => ProductCategory::query()->where('status', RecordStatus::Active)->orderBy('name')->pluck('name', 'id'))
                    ->searchable(),
                Select::make('unit')->options(collect(config('oms.units'))->mapWithKeys(fn ($u, $k) => [$k => $u['label'].($u['allows_decimal'] ? ' (decimal)' : '')]))
                    ->default('pcs')->required()->live(),
                Select::make('status')->options(RecordStatus::class)->default(RecordStatus::Active->value)->required(),
                Textarea::make('description')->maxLength(2000)->columnSpanFull(),
            ]),
            Section::make('Pricing & tax')->columns(4)->schema([
                TextInput::make('cost_price')->label('Purchase price')->numeric()->minValue(0)->default(0)->prefix(fn () => Money::currency()),
                TextInput::make('selling_price')->numeric()->minValue(0)->required()->prefix(fn () => Money::currency()),
                Select::make('tax_rate_id')->label('Tax')
                    ->options(fn () => TaxRate::query()->where('status', RecordStatus::Active)->orderBy('rate')->pluck('name', 'id'))
                    ->placeholder('No tax')
                    ->visible(fn () => TenantContext::tenant()?->tax_mode?->value !== 'none'),
                TextInput::make('hsn_code')->label('HSN / SAC')->maxLength(20)
                    ->visible(fn () => TenantContext::tenant()?->tax_mode?->value === 'gst_india'),
            ]),
            Section::make('Stock')->columns(2)->schema([
                TextInput::make('opening_stock')->label('Opening stock')->numeric()->minValue(0)->default(0)
                    ->helperText('Recorded in the inventory ledger. Later changes use "Adjust stock".')
                    ->step(fn (Get $get) => config("oms.units.{$get('unit')}.allows_decimal") ? 0.001 : 1)
                    ->dehydrated(false)
                    ->visibleOn('create'),
                TextInput::make('minimum_stock')->label('Low-stock alert level')->numeric()->minValue(0)->default(0),
            ]),
            Section::make('Barcodes & image')->columns(2)->schema([
                Repeater::make('barcodes')->relationship()
                    ->schema([
                        TextInput::make('barcode')->required()->maxLength(100)
                            ->unique(table: ProductBarcode::class, column: 'barcode', ignoreRecord: true, modifyRuleUsing: self::tenantUnique()),
                        Select::make('barcode_type')->options(BarcodeType::class)->default(BarcodeType::Ean13->value)->required(),
                    ])
                    ->columns(2)->defaultItems(0)->addActionLabel('Add barcode / QR'),
                FileUpload::make('image')->image()->imageEditor()->maxSize(2048)
                    ->disk('public')
                    ->directory(fn () => 'tenants/'.TenantContext::id().'/products'),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->schema([
                ImageEntry::make('image')->disk('public')->hiddenLabel()->height(120)->placeholder('No image'),
                TextEntry::make('name')->columnSpan(2)->weight('bold'),
                TextEntry::make('status')->badge(),
                TextEntry::make('sku')->label('SKU')->copyable(),
                TextEntry::make('category.name')->label('Category')->placeholder('—'),
                TextEntry::make('unit'),
                TextEntry::make('barcodes.barcode')->label('Barcodes')->badge()->placeholder('—'),
                TextEntry::make('cost_price')->label('Purchase price')->formatStateUsing(fn ($state) => Money::format($state)),
                TextEntry::make('selling_price')->formatStateUsing(fn ($state) => Money::format($state)),
                TextEntry::make('taxRate.name')->label('Tax')->placeholder('No tax'),
                TextEntry::make('hsn_code')->label('HSN')->placeholder('—'),
                TextEntry::make('stock')->label('In stock')->color(fn (Product $record) => self::isLow($record) ? 'danger' : 'success')->weight('bold'),
                TextEntry::make('minimum_stock')->label('Alert level'),
                TextEntry::make('description')->placeholder('—')->columnSpan(2),
            ]),
        ]);
    }

    public static function isLow(Product $product): bool
    {
        return (float) $product->stock <= (float) $product->minimum_stock;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'taxRate', 'barcodes']))
            ->defaultSort('name')
            ->columns([
                ImageColumn::make('image')->disk('public')->square()->size(40)->label(''),
                TextColumn::make('name')->searchable()->sortable()->weight('medium')
                    ->description(fn (Product $record) => $record->sku),
                TextColumn::make('sku')->label('SKU')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('barcode_search')->label('Barcode')->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Product $record) => $record->barcodes->pluck('barcode')->implode(', '))
                    ->searchable(query: fn (Builder $query, string $search) => $query->orWhereHas('barcodes', fn (Builder $q) => $q->where('barcode', 'like', "%{$search}%"))),
                TextColumn::make('category.name')->label('Category')->placeholder('—')->sortable(),
                TextColumn::make('selling_price')->label('Price')->sortable()->formatStateUsing(fn ($state) => Money::format($state)),
                TextColumn::make('taxRate.name')->label('Tax')->placeholder('—')->toggleable(),
                TextColumn::make('stock')->sortable()
                    ->formatStateUsing(fn (Product $record) => rtrim(rtrim((string) $record->stock, '0'), '.').' '.$record->unit)
                    ->badge()->color(fn (Product $record) => self::isLow($record) ? 'danger' : 'success'),
                TextColumn::make('status')->badge(),
            ])
            ->filters([
                SelectFilter::make('category_id')->label('Category')->relationship('category', 'name'),
                SelectFilter::make('status')->options(RecordStatus::class),
                Filter::make('low_stock')->label('Low stock only')->query(fn (Builder $query) => $query->lowStock()),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                self::adjustStockAction(),
            ]);
    }

    public static function adjustStockAction(): Action
    {
        return Action::make('adjustStock')
            ->label('Adjust stock')
            ->icon(Heroicon::OutlinedArrowsUpDown)
            ->color('gray')
            ->visible(fn () => auth()->user()?->can('inventory.adjust') && app(PlanLimitService::class)->hasFeature(TenantContext::tenant(), 'inventory'))
            ->schema(fn (Product $record) => [
                Select::make('type')->options([
                    'add' => 'Add stock (purchase / received)',
                    'deduct' => 'Deduct stock (damaged / lost)',
                    'count' => 'Set to counted quantity (stock take)',
                ])->required()->default('add')->live(),
                TextInput::make('quantity')->numeric()->minValue(0)->required()
                    ->label(fn (Get $get) => $get('type') === 'count' ? 'Counted quantity' : 'Quantity')
                    ->helperText("Current stock: {$record->stock} {$record->unit}"),
                Textarea::make('remarks')->required()->maxLength(500),
            ])
            ->action(function (Product $record, array $data, Action $action): void {
                /** @var User $user */
                $user = auth()->user();
                $inventory = app(InventoryService::class);

                try {
                    match ($data['type']) {
                        'add' => $inventory->add($record, (string) $data['quantity'], $data['remarks'], $user),
                        'deduct' => $inventory->deduct($record, (string) $data['quantity'], $data['remarks'], $user),
                        'count' => $inventory->adjustTo($record, (string) $data['quantity'], $data['remarks'], $user),
                    };
                    Notification::make()->success()->title('Stock updated')->body("{$record->name}: now ".$record->fresh()->stock." {$record->unit}")->send();
                } catch (DomainException $e) {
                    Notification::make()->danger()->title('Stock not changed')->body($e->getMessage())->send();
                    $action->halt();
                }
            });
    }

    public static function getRelations(): array
    {
        return [InventoryTransactionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'view' => ViewProduct::route('/{record}'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
