<?php

namespace App\Filament\Business\Resources\Customers;

use App\Enums\OrderStatus;
use App\Enums\RecordStatus;
use App\Filament\Business\Concerns\AuthorizesWithPermissions;
use App\Filament\Business\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Business\Resources\Customers\Pages\EditCustomer;
use App\Filament\Business\Resources\Customers\Pages\ListCustomers;
use App\Filament\Business\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Business\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Models\Customer;
use App\Support\Money;
use App\Tenancy\TenantContext;
use BackedEnum;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CustomerResource extends Resource
{
    use AuthorizesWithPermissions;

    protected static array $permissions = [
        'viewAny' => 'customers.view',
        'create' => 'customers.create',
        'update' => 'customers.update',
    ];

    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'mobile', 'email'];
    }

    /** The system walk-in customer cannot be edited. */
    public static function canEdit(Model $record): bool
    {
        return ! $record->is_walk_in && static::allowed('update');
    }

    public static function form(Schema $schema): Schema
    {
        $gst = fn () => TenantContext::tenant()?->tax_mode?->value === 'gst_india';

        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('mobile')->tel()->maxLength(20),
                TextInput::make('email')->email()->maxLength(255),
                Select::make('status')->options(RecordStatus::class)->default(RecordStatus::Active->value)->required(),
                Textarea::make('address')->maxLength(1000)->columnSpanFull(),
                TextInput::make('state')->maxLength(100)->datalist(config('oms.gst_states'))
                    ->helperText(fn () => $gst() ? 'Used for GST: a different state from your business means IGST.' : null),
                TextInput::make('tax_id')->label(fn () => $gst() ? 'GSTIN' : 'Tax ID')->maxLength(30),
                Textarea::make('notes')->maxLength(2000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->schema([
                TextEntry::make('name')->weight('bold'),
                TextEntry::make('mobile')->placeholder('—'),
                TextEntry::make('email')->placeholder('—'),
                TextEntry::make('status')->badge(),
                TextEntry::make('address')->placeholder('—')->columnSpan(2),
                TextEntry::make('state')->placeholder('—'),
                TextEntry::make('tax_id')->label('Tax ID')->placeholder('—'),
                TextEntry::make('orders_total')->label('Total purchases')
                    ->state(fn (Customer $record) => Money::format(self::spent($record))),
                TextEntry::make('notes')->placeholder('—')->columnSpan(3),
            ]),
        ]);
    }

    public static function spent(Customer $customer): string
    {
        return (string) $customer->orders()->whereNot('order_status', OrderStatus::Cancelled)
            ->selectRaw('COALESCE(SUM(total_amount - returned_total), 0) as spent')->value('spent');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount(['orders' => fn (Builder $q) => $q->whereNot('order_status', OrderStatus::Cancelled)])
                ->withMax('orders', 'created_at'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('medium')
                    ->description(fn (Customer $record) => $record->is_walk_in ? 'System customer for counter sales' : $record->tax_id),
                TextColumn::make('mobile')->searchable()->placeholder('—'),
                TextColumn::make('email')->searchable()->placeholder('—')->toggleable(),
                TextColumn::make('state')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('orders_count')->label('Orders')->badge()->color('info')->sortable(),
                TextColumn::make('orders_max_created_at')->label('Last order')->since()->placeholder('Never')->sortable(),
                TextColumn::make('status')->badge(),
            ])
            ->filters([SelectFilter::make('status')->options(RecordStatus::class)])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [OrdersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'view' => ViewCustomer::route('/{record}'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }
}
