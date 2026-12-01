<?php

namespace App\Filament\Business\Resources\Orders;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Filament\Business\Resources\Orders\Pages\ListOrders;
use App\Filament\Business\Resources\Orders\Pages\ViewOrder;
use App\Filament\Business\Resources\Orders\RelationManagers\ItemsRelationManager;
use App\Filament\Business\Resources\Orders\RelationManagers\PaymentsRelationManager;
use App\Filament\Business\Resources\Orders\RelationManagers\ReturnsRelationManager;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Orders are created by the Android app (OrderService). The portal lists
 * them and handles payments, returns and cancellations.
 * Users with only "orders.view_own" see the orders they created.
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'order_number';

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->can('orders.view_all') || $user->can('orders.view_own'));
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false; // orders are never edited — use payments, returns or cancellation
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Applies "own orders only" for users without orders.view_all. */
    public static function scopeVisibleOrders(Builder $query): Builder
    {
        $user = auth()->user();

        return $user instanceof User && ! $user->can('orders.view_all')
            ? $query->where('created_by', $user->id)
            : $query;
    }

    public static function getEloquentQuery(): Builder
    {
        return static::scopeVisibleOrders(parent::getEloquentQuery());
    }

    public static function infolist(Schema $schema): Schema
    {
        $money = fn (string $field) => TextEntry::make($field)->formatStateUsing(fn ($state, Order $record) => Money::format($state, $record->currency_code));

        return $schema->components([
            Section::make('Order')->columns(4)->schema([
                TextEntry::make('order_number')->weight('bold')->copyable(),
                TextEntry::make('created_at')->label('Date')->dateTime(),
                TextEntry::make('order_status')->label('Status')->badge(),
                TextEntry::make('payment_status')->label('Payment')->badge(),
                TextEntry::make('customer_snapshot.name')->label('Customer'),
                TextEntry::make('customer_snapshot.mobile')->label('Mobile')->placeholder('—'),
                TextEntry::make('creator.name')->label('Created by')
                    ->formatStateUsing(fn ($state, Order $record) => $record->guest_name ? "{$record->guest_name} (guest)" : $state),
                TextEntry::make('tax_mode')->label('Tax')->badge()
                    ->formatStateUsing(fn ($state, Order $record) => $state?->getLabel().($record->is_inter_state ? ' · IGST' : '').($record->prices_include_tax ? ' · incl.' : '')),
                TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
                TextEntry::make('cancellation_reason')->label('Cancelled because')->placeholder('—')->columnSpanFull()
                    ->visible(fn (Order $record) => $record->order_status === OrderStatus::Cancelled),
            ]),
            Section::make('Amounts')->columns(5)->schema([
                $money('subtotal')->label('Subtotal (after item discounts)'),
                $money('discount_amount')->label('Order discount')
                    ->helperText(fn (Order $record) => $record->discount_type?->value === 'percentage' ? rtrim(rtrim((string) $record->discount_value, '0'), '.').'%' : null),
                $money('taxable_total')->label('Taxable value'),
                $money('tax_amount')->label('Tax')
                    ->helperText(fn (Order $record) => $record->tax_mode?->value === 'gst_india'
                        ? ($record->is_inter_state ? 'IGST '.Money::format($record->igst_total, $record->currency_code) : 'CGST '.Money::format($record->cgst_total, $record->currency_code).' + SGST '.Money::format($record->sgst_total, $record->currency_code))
                        : null),
                $money('total_amount')->label('Total')->weight('bold')
                    ->helperText(fn (Order $record) => (float) $record->round_off != 0 ? 'Round-off '.Money::format($record->round_off, $record->currency_code) : null),
                $money('paid_total')->label('Paid'),
                $money('refunded_total')->label('Refunded'),
                $money('returned_total')->label('Returned value'),
                TextEntry::make('balance')->label('Balance due')->weight('bold')
                    ->state(fn (Order $record) => Money::format((string) app(\App\Services\Orders\PaymentService::class)->balanceDue($record), $record->currency_code)),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['creator', 'invoice']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('order_number')->label('Order #')->searchable()->sortable()->weight('medium'),
                TextColumn::make('created_at')->label('Date')->dateTime('d M Y, H:i')->sortable(),
                TextColumn::make('customer_snapshot.name')->label('Customer')
                    ->searchable(query: fn (Builder $query, string $search) => $query->orWhereHas('customer', fn (Builder $q) => $q->where('name', 'like', "%{$search}%")->orWhere('mobile', 'like', "%{$search}%"))),
                TextColumn::make('creator.name')->label('Employee')
                    ->formatStateUsing(fn ($state, Order $record) => $record->guest_name ? "{$record->guest_name} (guest)" : $state)->toggleable(),
                TextColumn::make('subtotal')->formatStateUsing(fn ($state, Order $record) => Money::format($state, $record->currency_code))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('discount_amount')->label('Discount')->formatStateUsing(fn ($state, Order $record) => Money::format($state, $record->currency_code))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('tax_amount')->label('Tax')->formatStateUsing(fn ($state, Order $record) => Money::format($state, $record->currency_code))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('total_amount')->label('Total')->sortable()->weight('medium')
                    ->formatStateUsing(fn ($state, Order $record) => Money::format($state, $record->currency_code)),
                TextColumn::make('payment_status')->label('Payment')->badge(),
                TextColumn::make('order_status')->label('Status')->badge(),
                TextColumn::make('invoice.invoice_number')->label('Invoice')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('date')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d)))
                    ->indicateUsing(fn (array $data) => array_filter([
                        ($data['from'] ?? null) ? 'From '.$data['from'] : null,
                        ($data['until'] ?? null) ? 'Until '.$data['until'] : null,
                    ])),
                SelectFilter::make('customer_id')->label('Customer')
                    ->options(fn () => Customer::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('created_by')->label('Employee')
                    ->options(fn () => User::query()->orderBy('name')->pluck('name', 'id'))->searchable()
                    ->visible(fn () => auth()->user()?->can('orders.view_all')),
                SelectFilter::make('order_status')->label('Status')->options(OrderStatus::class),
                SelectFilter::make('payment_status')->label('Payment')->options(OrderPaymentStatus::class),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getRelations(): array
    {
        return [ItemsRelationManager::class, PaymentsRelationManager::class, ReturnsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}
