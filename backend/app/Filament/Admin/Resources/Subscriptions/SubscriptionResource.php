<?php

namespace App\Filament\Admin\Resources\Subscriptions;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Filament\Admin\Actions\AdminActions;
use App\Filament\Admin\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Filament\Admin\Resources\Subscriptions\Pages\ViewSubscription;
use App\Filament\Admin\Resources\Subscriptions\RelationManagers\HistoryRelationManager;
use App\Filament\Admin\Resources\Subscriptions\RelationManagers\PaymentsRelationManager;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 1;

    /** Subscriptions are created from a business (assign / renew / change plan). */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->schema([
                TextEntry::make('tenant.business_name')->label('Business')
                    ->url(fn (Subscription $record) => TenantResource::getUrl('view', ['record' => $record->tenant_id])),
                TextEntry::make('plan_snapshot.name')->label('Plan'),
                TextEntry::make('billing_cycle')->badge(),
                TextEntry::make('status')->badge(),
                TextEntry::make('price')->money(fn (Subscription $record) => $record->currency_code),
                TextEntry::make('start_date')->dateTime()->placeholder('Starts on approval'),
                TextEntry::make('end_date')->dateTime()->placeholder('—'),
                TextEntry::make('approved_at')->dateTime()->placeholder('—'),
                TextEntry::make('plan_snapshot.product_limit')->label('Product limit')->placeholder('Unlimited'),
                TextEntry::make('plan_snapshot.employee_limit')->label('Employee limit')->placeholder('Unlimited'),
                TextEntry::make('approver.name')->label('Approved by')->placeholder('—'),
                TextEntry::make('notes')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('tenant'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('tenant.business_name')->label('Business')->searchable()->sortable()
                    ->description(fn (Subscription $record) => $record->tenant?->business_code),
                TextColumn::make('plan_snapshot.name')->label('Plan'),
                TextColumn::make('billing_cycle')->badge(),
                TextColumn::make('price')->money(fn (Subscription $record) => $record->currency_code)->sortable(),
                TextColumn::make('start_date')->date()->sortable()->placeholder('—'),
                TextColumn::make('end_date')->date()->sortable()->placeholder('—')
                    ->description(fn (Subscription $record) => self::relativeEnd($record)),
                TextColumn::make('status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->options(SubscriptionStatus::class)->multiple(),
                SelectFilter::make('billing_cycle')->options(BillingCycle::class),
                SelectFilter::make('plan_id')->label('Plan')->options(fn () => SubscriptionPlan::query()->pluck('name', 'id')),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    AdminActions::recordPayment(),
                    AdminActions::extend(),
                    AdminActions::suspendSubscription(),
                    AdminActions::resumeSubscription(),
                    AdminActions::cancelSubscription(),
                ]),
            ]);
    }

    private static function relativeEnd(Subscription $record): ?string
    {
        if (! $record->end_date || ! in_array($record->status, [SubscriptionStatus::Active, SubscriptionStatus::Grace], true)) {
            return null;
        }

        return $record->end_date->isFuture()
            ? 'ends '.$record->end_date->diffForHumans(['parts' => 1])
            : 'ended '.$record->end_date->diffForHumans(['parts' => 1]);
    }

    public static function getRelations(): array
    {
        return [PaymentsRelationManager::class, HistoryRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptions::route('/'),
            'view' => ViewSubscription::route('/{record}'),
        ];
    }
}
