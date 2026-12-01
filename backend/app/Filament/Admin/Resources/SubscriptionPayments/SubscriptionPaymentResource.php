<?php

namespace App\Filament\Admin\Resources\SubscriptionPayments;

use App\Enums\SubscriptionPaymentMethod;
use App\Enums\SubscriptionPaymentStatus;
use App\Filament\Admin\Actions\AdminActions;
use App\Filament\Admin\Resources\SubscriptionPayments\Pages\CreateSubscriptionPayment;
use App\Filament\Admin\Resources\SubscriptionPayments\Pages\ListSubscriptionPayments;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Manual subscription payments: record → (super admin) approve / reject.
 * Payments are never edited or deleted; a wrong entry is rejected with a reason.
 */
class SubscriptionPaymentResource extends Resource
{
    protected static ?string $model = SubscriptionPayment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Payments';

    protected static ?string $modelLabel = 'payment';

    protected static ?string $slug = 'payments';

    public static function getNavigationBadge(): ?string
    {
        $count = SubscriptionPayment::query()->where('status', SubscriptionPaymentStatus::Pending)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Payments awaiting approval';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Payment')->columns(2)->schema([
                Select::make('tenant_id')->label('Business')
                    ->options(fn () => Tenant::query()->orderBy('business_name')->get()
                        ->mapWithKeys(fn (Tenant $t) => [$t->id => "{$t->business_name} ({$t->business_code})"]))
                    ->searchable()->required()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('subscription_id', null)),
                Select::make('subscription_id')->label('Subscription')
                    ->options(fn (Get $get) => ($tenant = Tenant::query()->find($get('tenant_id'))) ? AdminActions::payableSubscriptions($tenant) : [])
                    ->required()->live()
                    ->disabled(fn (Get $get) => blank($get('tenant_id')))
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('amount', Subscription::query()->find($state)?->price)),
                ...AdminActions::paymentFields(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['tenant', 'subscription', 'recorder', 'approver']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('tenant.business_name')->label('Business')->searchable()
                    ->description(fn (SubscriptionPayment $record) => $record->tenant?->business_code),
                TextColumn::make('subscription.plan_snapshot.name')->label('Plan')
                    ->description(fn (SubscriptionPayment $record) => $record->subscription?->billing_cycle?->getLabel()),
                TextColumn::make('amount')->money(fn (SubscriptionPayment $record) => $record->currency_code)->sortable(),
                TextColumn::make('payment_method')->label('Method')->badge(),
                TextColumn::make('payment_reference')->label('Reference')->searchable()->placeholder('—'),
                TextColumn::make('payment_date')->date()->sortable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('recorder.name')->label('Recorded by')->toggleable(),
                TextColumn::make('approver.name')->label('Approved / rejected by')->placeholder('—')->toggleable(),
                TextColumn::make('approved_at')->dateTime()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('rejection_reason')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('payment_method')->options(SubscriptionPaymentMethod::class),
            ])
            ->recordActions([AdminActions::approvePayment(), AdminActions::rejectPayment()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptionPayments::route('/'),
            'create' => CreateSubscriptionPayment::route('/create'),
        ];
    }
}
