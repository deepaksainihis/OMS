<?php

namespace App\Filament\Admin\Resources\Tenants;

use App\Enums\TaxMode;
use App\Enums\TenantStatus;
use App\Filament\Admin\Actions\AdminActions;
use App\Filament\Admin\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Admin\Resources\Tenants\Pages\EditTenant;
use App\Filament\Admin\Resources\Tenants\Pages\ListTenants;
use App\Filament\Admin\Resources\Tenants\Pages\ViewTenant;
use App\Filament\Admin\Resources\Tenants\RelationManagers\EmployeesRelationManager;
use App\Filament\Admin\Resources\Tenants\RelationManagers\HistoryRelationManager;
use App\Filament\Admin\Resources\Tenants\RelationManagers\PaymentsRelationManager;
use App\Filament\Admin\Resources\Tenants\RelationManagers\SubscriptionsRelationManager;
use App\Models\PlatformSetting;
use App\Models\Tenant;
use App\Services\Access\TenantAccessService;
use App\Services\PlanLimitService;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class TenantResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Businesses';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Businesses';

    protected static ?string $modelLabel = 'business';

    protected static ?string $slug = 'businesses';

    protected static ?string $recordTitleAttribute = 'business_name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['business_name', 'business_code', 'owner_name', 'mobile', 'email'];
    }

    /** Business details + settings (shared by create and edit). */
    public static function detailsSections(): array
    {
        return [
            Section::make('Business details')->columns(2)->schema([
                TextInput::make('business_name')->required()->maxLength(255),
                TextInput::make('business_code')
                    ->helperText('Unique code employees type when logging in (letters, numbers, dashes).')
                    ->required()->maxLength(30)->alphaDash()
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (?string $state) => strtoupper(trim((string) $state)))
                    ->disabledOn('edit'),
                TextInput::make('owner_name')->required()->maxLength(255),
                TextInput::make('email')->email()->required()->maxLength(255),
                TextInput::make('mobile')->tel()->required()->maxLength(20),
                Textarea::make('address')->maxLength(1000)->columnSpanFull(),
                TextInput::make('city')->maxLength(100),
                TextInput::make('state')->maxLength(100)->datalist(config('oms.gst_states')),
                TextInput::make('country')->maxLength(100)->default('India'),
            ]),
            Section::make('Business settings')->columns(2)->schema([
                Select::make('currency_code')->label('Currency')
                    ->options(collect(config('oms.currencies'))->mapWithKeys(fn ($c, $code) => [$code => "{$code} — {$c['name']}"]))
                    ->searchable()->required()->default('INR')
                    ->disabled(fn (?Tenant $record) => $record?->isCurrencyLocked() ?? false)
                    ->helperText(fn (?Tenant $record) => $record?->isCurrencyLocked() ? 'Locked: this business already has orders.' : 'Can be changed until the first order is placed.'),
                Select::make('tax_mode')->options(TaxMode::class)->required()->default(TaxMode::None->value),
                TextInput::make('tax_id')->label('Tax ID (GSTIN / VAT no.)')->maxLength(30),
                Select::make('timezone')->options(fn () => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                    ->searchable()->placeholder(fn () => 'Platform default ('.PlatformSetting::get('platform_timezone').')'),
                TextInput::make('grace_days')->label('Grace period (days)')->numeric()->integer()->minValue(0)->maxValue(90)
                    ->placeholder(fn () => 'Platform default ('.PlatformSetting::get('default_grace_days').')'),
            ]),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::detailsSections());
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Access')->columns(4)->schema([
                TextEntry::make('access')->label('Access status')->badge()
                    ->state(fn (Tenant $record) => app(TenantAccessService::class)->check($record)->label())
                    ->color(fn (Tenant $record) => app(TenantAccessService::class)->check($record)->color()),
                TextEntry::make('access_message')->label('Details')->columnSpan(3)
                    ->state(fn (Tenant $record) => app(TenantAccessService::class)->check($record)->message),
                TextEntry::make('plan')->label('Current plan')
                    ->state(fn (Tenant $record) => ($s = app(TenantAccessService::class)->effectiveSubscription($record))
                        ? $s->plan_snapshot['name'].' · '.$s->billing_cycle->getLabel() : '—'),
                TextEntry::make('period')->label('Current period')
                    ->state(fn (Tenant $record) => ($s = app(TenantAccessService::class)->effectiveSubscription($record))
                        ? $s->start_date->format('d M Y').' → '.$s->end_date->format('d M Y') : '—'),
                TextEntry::make('usage_products')->label('Products (active / limit)')
                    ->state(fn (Tenant $record) => self::usage($record, 'products')),
                TextEntry::make('usage_employees')->label('Employees (active / limit)')
                    ->state(fn (Tenant $record) => self::usage($record, 'employees')),
            ]),
            Section::make('Business')->columns(4)->schema([
                TextEntry::make('business_code')->badge()->color('gray'),
                TextEntry::make('business_name'),
                TextEntry::make('owner_name'),
                TextEntry::make('status')->badge(),
                TextEntry::make('email'),
                TextEntry::make('mobile'),
                TextEntry::make('address')->placeholder('—')->columnSpan(2),
                TextEntry::make('city')->placeholder('—'),
                TextEntry::make('state')->placeholder('—'),
                TextEntry::make('country')->placeholder('—'),
                TextEntry::make('suspension_reason')->placeholder('—')->visible(fn (Tenant $record) => $record->status === TenantStatus::Suspended),
            ]),
            Section::make('Settings')->columns(4)->collapsible()->schema([
                TextEntry::make('currency_code')->label('Currency'),
                TextEntry::make('tax_mode')->badge(),
                TextEntry::make('tax_id')->label('Tax ID')->placeholder('—'),
                TextEntry::make('timezone')->placeholder('Platform default'),
                TextEntry::make('grace')->label('Grace period')->state(fn (Tenant $record) => $record->effectiveGraceDays().' days'.($record->grace_days === null ? ' (platform default)' : '')),
                TextEntry::make('is_demo')->label('Data')->state(fn (Tenant $record) => $record->is_demo ? 'Demo' : 'Live')->badge()->color(fn (Tenant $record) => $record->is_demo ? 'warning' : 'success'),
                TextEntry::make('created_at')->label('Registered')->dateTime(),
            ]),
        ]);
    }

    private static function usage(Tenant $tenant, string $resource): string
    {
        $service = app(PlanLimitService::class);

        return $service->usage($tenant)[$resource].' / '.($service->limit($tenant, $resource) ?? '∞');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('business_code')->label('Code')->badge()->color('gray')->searchable()->sortable(),
                TextColumn::make('business_name')->label('Business')->searchable()->sortable()->weight('medium')
                    ->description(fn (Tenant $record) => $record->owner_name),
                TextColumn::make('mobile')->searchable()->toggleable(),
                TextColumn::make('city')->searchable()->toggleable(),
                TextColumn::make('currency_code')->label('Currency')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('access')->label('Access')->badge()
                    ->state(fn (Tenant $record) => app(TenantAccessService::class)->check($record)->label())
                    ->color(fn (Tenant $record) => app(TenantAccessService::class)->check($record)->color()),
                TextColumn::make('expires')->label('Paid until')
                    ->state(fn (Tenant $record) => app(TenantAccessService::class)->effectiveSubscription($record)?->end_date?->format('d M Y'))
                    ->placeholder('—'),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('created_at')->label('Registered')->date()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(TenantStatus::class),
                TernaryFilter::make('is_demo')->label('Demo data'),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    EditAction::make(),
                    AdminActions::recordPayment(),
                    AdminActions::changePlan(),
                    AdminActions::suspendBusiness(),
                    AdminActions::reactivateBusiness(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            SubscriptionsRelationManager::class,
            PaymentsRelationManager::class,
            EmployeesRelationManager::class,
            HistoryRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenants::route('/'),
            'create' => CreateTenant::route('/create'),
            'view' => ViewTenant::route('/{record}'),
            'edit' => EditTenant::route('/{record}/edit'),
        ];
    }
}
