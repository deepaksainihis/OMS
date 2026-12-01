<?php

namespace App\Filament\Business\Resources\Orders;

use App\Enums\OnlineChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentRecord;
use App\Models\User;
use App\Services\Orders\OrderService;
use App\Services\Orders\PaymentService;
use App\Services\Orders\ReturnService;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/** Order actions for the Business Portal; all logic lives in the services. */
final class OrderActions
{
    private static function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    private static function run(Action $action, Closure $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->success()->title($success)->send();
        } catch (DomainException $e) {
            Notification::make()->danger()->title('Not saved')->body($e->getMessage())->send();
            $action->halt();
        }
    }

    /** Reload the order page after a successful action so totals and tabs are current. */
    private static function reload(Action $action): Action
    {
        return $action->after(function ($livewire, $record): void {
            $orderId = $record instanceof Order ? $record->id : $record->order_id;
            $livewire->redirect(OrderResource::getUrl('view', ['record' => $orderId]), navigate: false);
        });
    }

    /**
     * Cash / cheque / online fields with method-specific required references.
     *
     * @param  bool  $withAmount  include the amount field
     */
    public static function paymentFields(bool $withAmount = true, ?Closure $defaultAmount = null, string $amountLabel = 'Amount'): array
    {
        $is = fn (string $method) => fn (Get $get) => ($get('method') instanceof PaymentMethod ? $get('method')->value : $get('method')) === $method;

        return array_values(array_filter([
            Select::make('method')->label('Payment method')->options(PaymentMethod::class)->default(PaymentMethod::Cash->value)->required()->live(),
            $withAmount ? TextInput::make('amount')->label($amountLabel)->numeric()->minValue(0.001)->required()->default($defaultAmount)->prefix(fn () => Money::currency()) : null,
            Select::make('channel')->label('Online channel')->options(OnlineChannel::class)->default(OnlineChannel::Upi->value)
                ->visible($is('online'))->required($is('online')),
            TextInput::make('reference')
                ->label(fn (Get $get) => $is('cheque')($get) ? 'Cheque number' : 'Transaction reference')
                ->maxLength(100)
                ->visible(fn (Get $get) => ! $is('cash')($get))->required(fn (Get $get) => ! $is('cash')($get)),
            TextInput::make('cheque_bank')->label('Bank')->maxLength(100)->visible($is('cheque'))->required($is('cheque')),
            DatePicker::make('cheque_date')->label('Cheque date')->default(now())->visible($is('cheque'))->required($is('cheque')),
            Textarea::make('notes')->maxLength(500),
        ]));
    }

    /** Normalises enum states from the form into plain values for the services. */
    private static function paymentData(array $data): array
    {
        return array_map(fn ($v) => $v instanceof \BackedEnum ? $v->value : $v, $data);
    }

    public static function recordPayment(): Action
    {
        return self::reload(Action::make('recordPayment')
            ->label('Record payment')
            ->icon(Heroicon::OutlinedBanknotes)
            ->visible(fn (Order $record) => self::user()->can('payments.create')
                && $record->order_status !== OrderStatus::Cancelled
                && app(PaymentService::class)->balanceDue($record)->isPositive())
            ->modalDescription(fn (Order $record) => 'Balance due: '.Money::format((string) app(PaymentService::class)->balanceDue($record), $record->currency_code))
            ->schema(fn (Order $record) => self::paymentFields(defaultAmount: fn () => (string) app(PaymentService::class)->balanceDue($record)))
            ->action(fn (Order $record, array $data, Action $action) => self::run($action,
                fn () => app(PaymentService::class)->record($record, self::paymentData($data), self::user()),
                'Payment recorded')));
    }

    public static function returnItems(): Action
    {
        return self::reload(Action::make('returnItems')
            ->label('Return items')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->modalWidth('4xl')
            ->visible(fn (Order $record) => self::user()->can('returns.create')
                && in_array($record->order_status, [OrderStatus::Confirmed, OrderStatus::PartiallyReturned], true))
            ->schema(fn (Order $record) => [
                Repeater::make('items')->label('Items')
                    ->schema([
                        Hidden::make('order_item_id'),
                        TextInput::make('product')->disabled()->dehydrated(false)->columnSpan(2),
                        TextInput::make('returnable')->label('Can return')->disabled()->dehydrated(false),
                        TextInput::make('quantity')->label('Return qty')->numeric()->minValue(0)->default(0)
                            ->maxValue(function (Get $get) use ($record): float {
                                $item = $record->items->firstWhere('id', (int) $get('order_item_id'));

                                return $item ? (float) $item->quantity - (float) $item->returned_quantity : 0;
                            }),
                        Toggle::make('restock')->label('Back to stock')->default(true)->inline(false),
                    ])
                    ->columns(5)
                    ->default(fn () => $record->items->filter(fn (OrderItem $i) => (float) $i->quantity > (float) $i->returned_quantity)
                        ->map(fn (OrderItem $i) => [
                            'order_item_id' => $i->id,
                            'product' => "{$i->product_name} ({$i->sku})",
                            'returnable' => rtrim(rtrim((string) ((float) $i->quantity - (float) $i->returned_quantity), '0'), '.'),
                            'quantity' => 0,
                            'restock' => true,
                        ])->values()->all())
                    ->addable(false)->deletable(false)->reorderable(false),
                Textarea::make('reason')->maxLength(500),
                Toggle::make('refund_now')->label('Refund the customer now')->default(true)->live()
                    ->visible(fn () => app(PaymentService::class)->netPaid($record)->isPositive()),
                Section::make('Refund')->description('The refund amount is calculated from the returned items (capped at what was paid).')
                    ->schema(self::paymentFields(withAmount: false))
                    ->columns(2)
                    ->visible(fn (Get $get) => (bool) $get('refund_now') && app(PaymentService::class)->netPaid($record)->isPositive()),
            ])
            ->action(function (Order $record, array $data, Action $action): void {
                $refund = ($data['refund_now'] ?? false) ? self::paymentData(array_intersect_key($data, array_flip(['method', 'channel', 'reference', 'cheque_bank', 'cheque_date', 'notes']))) : null;

                self::run($action, fn () => app(ReturnService::class)->create($record, $data['items'] ?? [], self::user(), $data['reason'] ?? null, $refund),
                    'Return recorded');
            }));
    }

    public static function cancel(): Action
    {
        return self::reload(Action::make('cancelOrder')
            ->label('Cancel order')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('All items go back to stock. Any amount paid is refunded with the method below.')
            ->visible(fn (Order $record) => self::user()->can('orders.cancel') && $record->order_status === OrderStatus::Confirmed)
            ->schema(fn (Order $record) => [
                Textarea::make('reason')->required()->maxLength(500),
                ...(app(PaymentService::class)->netPaid($record)->isPositive()
                    ? [Section::make('Refund of '.Money::format((string) app(PaymentService::class)->netPaid($record), $record->currency_code))
                        ->schema(self::paymentFields(withAmount: false))->columns(2)]
                    : []),
            ])
            ->action(fn (Order $record, array $data, Action $action) => self::run($action,
                fn () => app(OrderService::class)->cancel($record, self::user(), $data['reason'],
                    self::paymentData(array_intersect_key($data, array_flip(['method', 'channel', 'reference', 'cheque_bank', 'cheque_date']))) ?: ['method' => 'cash']),
                'Order cancelled')));
    }

    public static function downloadInvoice(): Action
    {
        return Action::make('downloadInvoice')
            ->label('Invoice PDF')
            ->icon(Heroicon::OutlinedDocumentArrowDown)
            ->color('gray')
            ->visible(fn () => self::user()->can('invoices.view') && app(\App\Services\Orders\InvoiceService::class)->featureEnabled())
            ->url(fn (Order $record) => route('business.orders.invoice', ['order' => $record->id]), shouldOpenInNewTab: true);
    }

    /** Two-sheet Excel export (order summary + items) for a date range, respecting "own orders only". */
    public static function exportOrders(): Action
    {
        return Action::make('exportOrders')
            ->label('Export to Excel')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->visible(fn () => self::user()->can('orders.export')
                && app(\App\Services\PlanLimitService::class)->hasFeature(\App\Tenancy\TenantContext::tenant(), 'excel_export'))
            ->schema([
                DatePicker::make('from')->default(now()->startOfMonth())->required(),
                DatePicker::make('until')->default(now())->required()->afterOrEqual('from'),
                Select::make('status')->label('Order status')->options(OrderStatus::class)->placeholder('All (incl. cancelled)'),
            ])
            ->action(function (array $data) {
                $tz = \App\Tenancy\TenantContext::tenant()->timezone ?? \App\Models\PlatformSetting::get('platform_timezone', 'UTC');
                $from = \Carbon\CarbonImmutable::parse($data['from'], $tz)->startOfDay()->utc();
                $until = \Carbon\CarbonImmutable::parse($data['until'], $tz)->endOfDay()->utc();
                $status = $data['status'] instanceof OrderStatus ? $data['status']->value : $data['status'];

                $query = OrderResource::scopeVisibleOrders(Order::query())
                    ->whereBetween('created_at', [$from, $until])
                    ->when($status, fn ($q) => $q->where('order_status', $status));

                app(\App\Services\ActivityLogger::class)->log('orders.exported', null, ['from' => $data['from'], 'until' => $data['until']]);

                return \Maatwebsite\Excel\Facades\Excel::download(
                    new \App\Exports\OrdersExport($query, $tz),
                    'orders-'.\App\Tenancy\TenantContext::tenant()->business_code.'-'.$data['from'].'-to-'.$data['until'].'.xlsx',
                );
            });
    }

    public static function settleCheque(bool $cleared): Action
    {
        return self::reload(Action::make($cleared ? 'chequeCleared' : 'chequeBounced')
            ->label($cleared ? 'Cleared' : 'Bounced')
            ->icon($cleared ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedExclamationTriangle)
            ->color($cleared ? 'success' : 'danger')
            ->requiresConfirmation()
            ->visible(fn (PaymentRecord $record) => $record->payment_status === PaymentRecordStatus::Pending && self::user()->can('payments.create'))
            ->action(fn (PaymentRecord $record, Action $action) => self::run($action,
                fn () => app(PaymentService::class)->settleCheque($record, $cleared),
                $cleared ? 'Cheque marked as cleared' : 'Cheque marked as bounced')));
    }
}
