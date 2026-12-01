<?php

namespace App\Filament\Business\Resources\ProductCategories;

use App\Enums\RecordStatus;
use App\Filament\Business\Concerns\AuthorizesWithPermissions;
use App\Filament\Business\Resources\ProductCategories\Pages\ManageProductCategories;
use App\Models\ProductCategory;
use App\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class ProductCategoryResource extends Resource
{
    use AuthorizesWithPermissions;

    protected static array $permissions = [
        'viewAny' => 'products.view',
        'create' => 'categories.manage',
        'update' => 'categories.manage',
        'delete' => 'categories.manage',
    ];

    protected static ?string $model = ProductCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Categories';

    protected static ?string $modelLabel = 'category';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(100)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('tenant_id', TenantContext::id())->whereNull('deleted_at')),
            Select::make('status')->options(RecordStatus::class)->default(RecordStatus::Active->value)->required(),
            Textarea::make('description')->maxLength(1000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('products'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->description(fn (ProductCategory $record) => $record->description),
                TextColumn::make('products_count')->label('Products')->badge()->color('info')->sortable(),
                TextColumn::make('status')->badge(),
            ])
            ->filters([SelectFilter::make('status')->options(RecordStatus::class)])
            ->recordActions([
                EditAction::make(),
                // Categories with products cannot be deleted — deactivate instead.
                DeleteAction::make()->visible(fn (ProductCategory $record) => $record->products_count === 0),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageProductCategories::route('/')];
    }
}
