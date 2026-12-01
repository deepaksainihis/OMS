<?php

namespace App\Filament\Admin\Resources\SubscriptionPlans;

use App\Enums\BillingCycle;
use App\Enums\RecordStatus;
use App\Enums\SubscriptionStatus;
use App\Filament\Admin\Resources\SubscriptionPlans\Pages\CreateSubscriptionPlan;
use App\Filament\Admin\Resources\SubscriptionPlans\Pages\EditSubscriptionPlan;
use App\Filament\Admin\Resources\SubscriptionPlans\Pages\ListSubscriptionPlans;
use App\Filament\Admin\Resources\SubscriptionPlans\Pages\ViewSubscriptionPlan;
use App\Filament\Admin\Resources\SubscriptionPlans\RelationManagers\SubscriptionsRelationManager;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class SubscriptionPlanResource extends Resource
{
    protected static ?string $model = SubscriptionPlan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Plans';

    protected static ?string $modelLabel = 'plan';

    protected static ?string $recordTitleAttribute = 'name';

    private static function currency(): string
    {
        return (string) PlatformSetting::get('platform_currency', 'INR');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Plan')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(100)->unique(ignoreRecord: true),
                Select::make('status')->options(RecordStatus::class)->default(RecordStatus::Active->value)->required(),
                Textarea::make('description')->maxLength(1000)->columnSpanFull(),
                TextInput::make('sort_order')->numeric()->integer()->default(0)->helperText('Lower numbers are listed first.'),
            ]),
            Section::make('Pricing')->columns(3)->schema([
                CheckboxList::make('billing_cycle_options')->label('Billing cycles offered')
                    ->options(BillingCycle::class)->required()->minItems(1)->live(),
                TextInput::make('monthly_price')->label('Monthly price (30 days)')->numeric()->minValue(0)
                    ->prefix(fn () => self::currency())
                    ->required(fn (Get $get) => in_array('monthly', self::cycles($get), true))
                    ->visible(fn (Get $get) => in_array('monthly', self::cycles($get), true)),
                TextInput::make('yearly_price')->label('Yearly price (365 days)')->numeric()->minValue(0)
                    ->prefix(fn () => self::currency())
                    ->required(fn (Get $get) => in_array('yearly', self::cycles($get), true))
                    ->visible(fn (Get $get) => in_array('yearly', self::cycles($get), true)),
            ]),
            Section::make('Limits')->description('Leave empty for unlimited. Limits are copied onto each subscription when it is created, so editing a plan does not change existing subscriptions.')
                ->columns(2)->schema([
                    TextInput::make('product_limit')->label('Active products')->numeric()->integer()->minValue(1)->placeholder('Unlimited'),
                    TextInput::make('employee_limit')->label('Active employees')->numeric()->integer()->minValue(1)->placeholder('Unlimited'),
                ]),
            Section::make('Features')->schema([
                Grid::make(3)->schema(collect(SubscriptionPlan::FEATURES)->map(
                    fn (string $label, string $key) => Toggle::make("features.{$key}")->label($label)->default(true)
                )->values()->all()),
            ]),
        ]);
    }

    /** Clears prices for cycles that are not offered (hidden fields are not submitted). */
    public static function normalize(array $data): array
    {
        $cycles = array_map(fn ($c) => $c instanceof BillingCycle ? $c->value : (string) $c, (array) ($data['billing_cycle_options'] ?? []));
        $data['billing_cycle_options'] = array_values($cycles);
        $data['monthly_price'] = in_array('monthly', $cycles, true) ? ($data['monthly_price'] ?? null) : null;
        $data['yearly_price'] = in_array('yearly', $cycles, true) ? ($data['yearly_price'] ?? null) : null;
        $data['product_limit'] = filled($data['product_limit'] ?? null) ? (int) $data['product_limit'] : null;
        $data['employee_limit'] = filled($data['employee_limit'] ?? null) ? (int) $data['employee_limit'] : null;
        $data['features'] = array_map('boolval', (array) ($data['features'] ?? []));

        return $data;
    }

    /** @return array<string> */
    private static function cycles(Get $get): array
    {
        return array_map(fn ($c) => $c instanceof BillingCycle ? $c->value : (string) $c, (array) ($get('billing_cycle_options') ?? []));
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Plan')->columns(4)->schema([
                TextEntry::make('name'),
                TextEntry::make('status')->badge(),
                TextEntry::make('monthly_price')->money(fn () => self::currency())->placeholder('Not offered'),
                TextEntry::make('yearly_price')->money(fn () => self::currency())->placeholder('Not offered'),
                TextEntry::make('product_limit')->placeholder('Unlimited'),
                TextEntry::make('employee_limit')->placeholder('Unlimited'),
                TextEntry::make('description')->placeholder('—')->columnSpan(2),
            ]),
            Section::make('Features')->columns(5)->schema(collect(SubscriptionPlan::FEATURES)->map(
                fn (string $label, string $key) => IconEntry::make("features.{$key}")->label($label)->boolean()
            )->values()->all()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount([
                'subscriptions as live_subscriptions_count' => fn (Builder $q) => $q->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Grace, SubscriptionStatus::Scheduled]),
            ]))
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium')->description(fn (SubscriptionPlan $record) => $record->description),
                TextColumn::make('monthly_price')->money(fn () => self::currency())->placeholder('—')->sortable(),
                TextColumn::make('yearly_price')->money(fn () => self::currency())->placeholder('—')->sortable(),
                TextColumn::make('product_limit')->label('Products')->placeholder('Unlimited'),
                TextColumn::make('employee_limit')->label('Employees')->placeholder('Unlimited'),
                TextColumn::make('live_subscriptions_count')->label('Businesses')->badge()->color('info'),
                TextColumn::make('status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->options(RecordStatus::class),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                self::toggleStatusAction(),
                DeleteAction::make()->visible(fn (SubscriptionPlan $record) => ! $record->subscriptions()->exists()),
            ]);
    }

    public static function toggleStatusAction(): Action
    {
        return Action::make('toggleStatus')
            ->label(fn (SubscriptionPlan $record) => $record->status === RecordStatus::Active ? 'Deactivate' : 'Activate')
            ->icon(fn (SubscriptionPlan $record) => $record->status === RecordStatus::Active ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedEye)
            ->color(fn (SubscriptionPlan $record) => $record->status === RecordStatus::Active ? 'warning' : 'success')
            ->requiresConfirmation()
            ->modalDescription('Inactive plans cannot be assigned to new subscriptions. Existing subscriptions are not affected.')
            ->action(fn (SubscriptionPlan $record) => $record->update([
                'status' => $record->status === RecordStatus::Active ? RecordStatus::Inactive : RecordStatus::Active,
            ]));
    }

    public static function getRelations(): array
    {
        return [SubscriptionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptionPlans::route('/'),
            'create' => CreateSubscriptionPlan::route('/create'),
            'view' => ViewSubscriptionPlan::route('/{record}'),
            'edit' => EditSubscriptionPlan::route('/{record}/edit'),
        ];
    }
}
