<?php

namespace App\Filament\Admin\Actions;

use App\Enums\BillingCycle;
use App\Enums\RecordStatus;
use App\Enums\SubscriptionPaymentMethod;
use App\Enums\SubscriptionPaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Exceptions\DomainException;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\BusinessService;
use App\Services\SubscriptionService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Reusable Super Admin actions. Every action delegates to a service (which
 * validates state, writes history and runs in a transaction) and converts
 * business-rule violations into a danger notification.
 */
final class AdminActions
{
    private static function admin(): PlatformUser
    {
        /** @var PlatformUser */
        return auth('platform')->user();
    }

    private static function run(Action $action, Closure $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->success()->title($success)->send();
        } catch (DomainException $e) {
            Notification::make()->danger()->title('Action not allowed')->body($e->getMessage())->send();
            $action->halt();
        }
    }

    private static function tenantOf(Model $record): Tenant
    {
        return $record instanceof Tenant ? $record : Tenant::query()->findOrFail($record->getAttribute('tenant_id'));
    }

    // ---------------------------------------------------------------- payments

    public static function approvePayment(): Action
    {
        return Action::make('approvePayment')
            ->label('Approve')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Approve payment')
            ->modalDescription(fn (SubscriptionPayment $record) => "Approve {$record->currency_code} ".number_format((float) $record->amount, 2)." from {$record->tenant?->business_name}? The subscription will be activated according to the renewal rules.")
            ->visible(fn (SubscriptionPayment $record) => $record->status === SubscriptionPaymentStatus::Pending && self::admin()->canApprovePayments())
            ->action(fn (SubscriptionPayment $record, Action $action) => self::run($action,
                fn () => app(SubscriptionService::class)->approvePayment($record, self::admin()),
                'Payment approved and subscription activated'));
    }

    public static function rejectPayment(): Action
    {
        return Action::make('rejectPayment')
            ->label('Reject')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->schema([Textarea::make('reason')->label('Reason')->required()->maxLength(500)])
            ->visible(fn (SubscriptionPayment $record) => $record->status === SubscriptionPaymentStatus::Pending && self::admin()->canApprovePayments())
            ->action(fn (SubscriptionPayment $record, array $data, Action $action) => self::run($action,
                fn () => app(SubscriptionService::class)->rejectPayment($record, self::admin(), $data['reason']),
                'Payment rejected'));
    }

    /** Payment form fields for a known subscription. */
    public static function paymentFields(?Closure $defaultAmount = null): array
    {
        return [
            TextInput::make('amount')->numeric()->minValue(0.01)->required()
                ->prefix(fn () => PlatformSetting::get('platform_currency'))
                ->default($defaultAmount),
            Select::make('payment_method')->options(SubscriptionPaymentMethod::class)->required()->default(SubscriptionPaymentMethod::BankTransfer->value),
            TextInput::make('payment_reference')->label('Reference (UTR / cheque / receipt no.)')->maxLength(100),
            DatePicker::make('payment_date')->required()->default(now())->maxDate(now()),
            Textarea::make('notes')->maxLength(1000),
        ];
    }

    /** Record a payment against the business's open (pending) subscription. */
    public static function recordPayment(): Action
    {
        return Action::make('recordPayment')
            ->label('Record payment')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('primary')
            ->schema(fn (Model $record) => [
                Select::make('subscription_id')
                    ->label('For subscription')
                    ->options(fn () => self::payableSubscriptions(self::tenantOf($record)))
                    ->default(fn () => $record instanceof Subscription ? $record->id : array_key_first(self::payableSubscriptions(self::tenantOf($record))))
                    ->required(),
                ...self::paymentFields(fn () => $record instanceof Subscription ? $record->price : null),
            ])
            ->visible(fn (Model $record) => self::payableSubscriptions(self::tenantOf($record)) !== [])
            ->action(function (Model $record, array $data, Action $action): void {
                $subscription = Subscription::query()->where('tenant_id', self::tenantOf($record)->id)->findOrFail($data['subscription_id']);
                self::run($action, fn () => app(SubscriptionService::class)->recordPayment($subscription, $data, self::admin()),
                    'Payment recorded — awaiting approval');
            });
    }

    /** @return array<int, string> */
    public static function payableSubscriptions(Tenant $tenant): array
    {
        return Subscription::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('status', [SubscriptionStatus::PendingPayment, SubscriptionStatus::Active, SubscriptionStatus::Grace, SubscriptionStatus::Scheduled])
            ->latest('id')->get()
            ->mapWithKeys(fn (Subscription $s) => [$s->id => "#{$s->id} · {$s->plan_snapshot['name']} · {$s->billing_cycle->getLabel()} · {$s->status->getLabel()} · {$s->currency_code} ".number_format((float) $s->price, 2)])
            ->all();
    }

    // ----------------------------------------------------------- subscriptions

    /** Renew on the same plan, or upgrade / downgrade to another plan. */
    public static function changePlan(): Action
    {
        return Action::make('changePlan')
            ->label('Renew / change plan')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->modalDescription('Creates a new subscription in "Pending payment". It becomes active when its payment is approved (scheduled after the current period if one is still running).')
            ->schema(fn (Model $record) => self::planFields(self::currentPlanId(self::tenantOf($record))))
            ->action(function (Model $record, array $data, Action $action): void {
                $tenant = self::tenantOf($record);
                $plan = SubscriptionPlan::query()->findOrFail($data['plan_id']);
                $cycle = BillingCycle::from($data['billing_cycle']);
                $service = app(SubscriptionService::class);

                self::run($action, fn () => $plan->id === self::currentPlanId($tenant)
                    ? $service->createPending($tenant, $plan, $cycle, self::admin(), 'renewal')
                    : $service->changePlan($tenant, $plan, $cycle, self::admin()),
                    'Subscription created — record and approve the payment to activate it');
            });
    }

    public static function planFields(?int $defaultPlanId = null): array
    {
        return [
            Select::make('plan_id')->label('Plan')
                ->options(fn () => SubscriptionPlan::query()->where('status', RecordStatus::Active)->orderBy('sort_order')->pluck('name', 'id'))
                ->default($defaultPlanId)
                ->required()->live(),
            Select::make('billing_cycle')
                ->options(function (Get $get): array {
                    $plan = SubscriptionPlan::query()->find($get('plan_id'));

                    return collect($plan?->billing_cycle_options ?? [])
                        ->mapWithKeys(fn (string $c) => [$c => BillingCycle::from($c)->getLabel().' — '.PlatformSetting::get('platform_currency').' '.number_format((float) $plan->priceFor(BillingCycle::from($c)), 2)])
                        ->all();
                })
                ->required(),
        ];
    }

    private static function currentPlanId(Tenant $tenant): ?int
    {
        return Subscription::query()->where('tenant_id', $tenant->id)
            ->whereNot('status', SubscriptionStatus::Cancelled)->latest('id')->value('plan_id');
    }

    public static function extend(): Action
    {
        return Action::make('extend')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->schema([
                TextInput::make('days')->numeric()->integer()->minValue(1)->maxValue(3650)->required()->default(7),
                Textarea::make('notes')->label('Reason')->required()->maxLength(500),
            ])
            ->visible(fn (Subscription $record) => in_array($record->status, [SubscriptionStatus::Active, SubscriptionStatus::Grace, SubscriptionStatus::Scheduled, SubscriptionStatus::Suspended], true))
            ->action(fn (Subscription $record, array $data, Action $action) => self::run($action,
                fn () => app(SubscriptionService::class)->extend($record, (int) $data['days'], self::admin(), $data['notes']),
                "Subscription extended by {$data['days']} day(s)"));
    }

    public static function suspendSubscription(): Action
    {
        return Action::make('suspendSubscription')
            ->label('Suspend')
            ->icon(Heroicon::OutlinedPauseCircle)
            ->color('danger')
            ->requiresConfirmation()
            ->schema([Textarea::make('reason')->required()->maxLength(500)])
            ->visible(fn (Subscription $record) => in_array($record->status, [SubscriptionStatus::Active, SubscriptionStatus::Grace], true))
            ->action(fn (Subscription $record, array $data, Action $action) => self::run($action,
                fn () => app(SubscriptionService::class)->suspend($record, self::admin(), $data['reason']),
                'Subscription suspended'));
    }

    public static function resumeSubscription(): Action
    {
        return Action::make('resumeSubscription')
            ->label('Resume')
            ->icon(Heroicon::OutlinedPlayCircle)
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (Subscription $record) => $record->status === SubscriptionStatus::Suspended)
            ->action(fn (Subscription $record, Action $action) => self::run($action,
                fn () => app(SubscriptionService::class)->resume($record, self::admin()),
                'Subscription resumed'));
    }

    public static function cancelSubscription(): Action
    {
        return Action::make('cancelSubscription')
            ->label('Cancel')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('Cancelling ends this subscription. Business data is kept.')
            ->schema([Textarea::make('reason')->required()->maxLength(500)])
            ->visible(fn (Subscription $record) => ! in_array($record->status, [SubscriptionStatus::Cancelled, SubscriptionStatus::Expired], true))
            ->action(fn (Subscription $record, array $data, Action $action) => self::run($action,
                fn () => app(SubscriptionService::class)->cancel($record, self::admin(), $data['reason']),
                'Subscription cancelled'));
    }

    // ---------------------------------------------------------------- business

    public static function suspendBusiness(): Action
    {
        return Action::make('suspendBusiness')
            ->label('Suspend business')
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('All users of this business (portal and app) lose access immediately. Data is kept. This is separate from subscription expiry.')
            ->schema([Textarea::make('reason')->required()->maxLength(500)])
            ->visible(fn (Tenant $record) => $record->status !== TenantStatus::Suspended)
            ->action(fn (Tenant $record, array $data, Action $action) => self::run($action,
                fn () => app(BusinessService::class)->suspend($record, $data['reason'], self::admin()),
                'Business suspended'));
    }

    public static function reactivateBusiness(): Action
    {
        return Action::make('reactivateBusiness')
            ->label('Reactivate business')
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (Tenant $record) => $record->status === TenantStatus::Suspended)
            ->action(fn (Tenant $record, Action $action) => self::run($action,
                fn () => app(BusinessService::class)->reactivate($record, self::admin()),
                'Business reactivated'));
    }
}
