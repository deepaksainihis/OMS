<?php

namespace App\Filament\Business\Resources\TaxRates;

use App\Enums\RecordStatus;
use App\Filament\Business\Concerns\AuthorizesWithPermissions;
use App\Filament\Business\Resources\TaxRates\Pages\ManageTaxRates;
use App\Models\TaxRate;
use App\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * Tax rates assigned to products. Rates are copied onto each order item when
 * sold, so editing a rate never changes past orders. Rates in use can only
 * be deactivated.
 */
class TaxRateResource extends Resource
{
    use AuthorizesWithPermissions;

    protected static array $permissions = [
        'viewAny' => 'settings.manage',
        'create' => 'settings.manage',
        'update' => 'settings.manage',
    ];

    protected static ?string $model = TaxRate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Tax rates';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(50)->placeholder('e.g. GST 18% or VAT 5%')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('tenant_id', TenantContext::id())),
            TextInput::make('rate')->label('Rate (%)')->numeric()->minValue(0)->maxValue(100)->required()->suffix('%'),
            Select::make('status')->options(RecordStatus::class)->default(RecordStatus::Active->value)->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('products'))
            ->defaultSort('rate')
            ->columns([
                TextColumn::make('name')->weight('medium'),
                TextColumn::make('rate')->suffix('%')->formatStateUsing(fn ($state) => rtrim(rtrim((string) $state, '0'), '.')),
                TextColumn::make('products_count')->label('Products')->badge()->color('info'),
                TextColumn::make('status')->badge(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTaxRates::route('/')];
    }
}
