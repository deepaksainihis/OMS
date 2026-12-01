<?php

namespace App\Services;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionPaymentMethod;
use App\Enums\SubscriptionPaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Exceptions\DomainException;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\Subscription;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Subscription lifecycle (see docs/subscription-workflow.md).
 * Platform-level service: runs in bypass mode and always sets tenant_id
 * explicitly. Every action writes an append-only history row.
 */
class SubscriptionService
{
    public function createPending(Tenant $tenant, SubscriptionPlan $plan, BillingCycle $cycle, ?PlatformUser $by = null, string $action = 'assigned'): Subscription
    {
        if (! $plan->offersCycle($cycle)) {
            throw new DomainException("Plan {$plan->name} does not offer {$cycle->getLabel()} billing.", 'INVALID_BILLING_CYCLE');
        }

        return TenantContext::bypass(fn () => DB::transaction(function () use ($tenant, $plan, $cycle, $by, $action): Subscription {
            $subscription = (new Subscription)->forceFill([
                'tenant_id' => $tenant->id,
                'plan_id' => $plan->id,
                'billing_cycle' => $cycle,
                'price' => $plan->priceFor($cycle) ?? '0',
                'currency_code' => PlatformSetting::get('platform_currency', 'INR'),
                'plan_snapshot' => $plan->snapshot(),
                'status' => SubscriptionStatus::PendingPayment,
            ]);
            $subscription->save();

            $this->history($subscription, $action, null, $subscription->only(['plan_id', 'billing_cycle', 'price', 'status']), $by);

            return $subscription;
        }));
    }

    public function recordPayment(Subscription $subscription, array $data, PlatformUser $by): SubscriptionPayment
    {
        return TenantContext::bypass(fn () => DB::transaction(function () use ($subscription, $data, $by): SubscriptionPayment {
            $payment = (new SubscriptionPayment)->forceFill([
                'tenant_id' => $subscription->tenant_id,
                'subscription_id' => $subscription->id,
                'amount' => $data['amount'],
                'currency_code' => $subscription->currency_code,
                'payment_method' => SubscriptionPaymentMethod::from($data['payment_method'] instanceof SubscriptionPaymentMethod ? $data['payment_method']->value : $data['payment_method']),
                'payment_reference' => $data['payment_reference'] ?? null,
                'payment_date' => $data['payment_date'],
                'notes' => $data['notes'] ?? null,
                'status' => SubscriptionPaymentStatus::Pending,
                'recorded_by' => $by->id,
            ]);
            $payment->save();

            $this->history($subscription, 'payment_recorded', null, ['payment_id' => $payment->id, 'amount' => $payment->amount], $by);

            return $payment;
        }));
    }

    /**
     * Approve a pending payment and activate its subscription:
     *  - no running subscription           → active from now
     *  - current one active (not yet ended)→ scheduled, starts at its end_date
     *  - current one in grace              → active from the OLD end_date
     *                                         (grace days are not free days)
     */
    public function approvePayment(SubscriptionPayment $payment, PlatformUser $by, ?CarbonImmutable $now = null): Subscription
    {
        if (! $by->canApprovePayments()) {
            throw DomainException::notAllowed('Only an authorized Super Admin can approve payments.', 'APPROVAL_NOT_ALLOWED');
        }

        $now ??= CarbonImmutable::now();

        return TenantContext::bypass(fn () => DB::transaction(function () use ($payment, $by, $now): Subscription {
            /** @var SubscriptionPayment $payment */
            $payment = SubscriptionPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== SubscriptionPaymentStatus::Pending) {
                throw new DomainException('Only pending payments can be approved.', 'PAYMENT_NOT_PENDING');
            }

            $payment->forceFill([
                'status' => SubscriptionPaymentStatus::Approved,
                'approved_by' => $by->id,
                'approved_at' => $now,
            ])->save();

            /** @var Subscription $subscription */
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($payment->subscription_id);
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($subscription->tenant_id);

            if ($subscription->status === SubscriptionStatus::PendingPayment) {
                $this->activate($subscription, $tenant, $by, $now);
            }

            $this->history($subscription, 'payment_approved', null, ['payment_id' => $payment->id, 'amount' => $payment->amount], $by);

            if ($tenant->status === TenantStatus::Pending) {
                $tenant->forceFill(['status' => TenantStatus::Active])->save();
            }

            return $subscription->refresh();
        }));
    }

    public function rejectPayment(SubscriptionPayment $payment, PlatformUser $by, string $reason): void
    {
        if (! $by->canApprovePayments()) {
            throw DomainException::notAllowed('Only an authorized Super Admin can reject payments.', 'APPROVAL_NOT_ALLOWED');
        }

        TenantContext::bypass(fn () => DB::transaction(function () use ($payment, $by, $reason): void {
            $payment = SubscriptionPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== SubscriptionPaymentStatus::Pending) {
                throw new DomainException('Only pending payments can be rejected.', 'PAYMENT_NOT_PENDING');
            }

            $payment->forceFill([
                'status' => SubscriptionPaymentStatus::Rejected,
                'approved_by' => $by->id,
                'approved_at' => now(),
                'rejection_reason' => $reason,
            ])->save();

            $this->history($payment->subscription, 'payment_rejected', null, ['payment_id' => $payment->id, 'reason' => $reason], $by);
        }));
    }

    private function activate(Subscription $subscription, Tenant $tenant, PlatformUser $by, CarbonImmutable $now): void
    {
        $current = Subscription::query()
            ->where('tenant_id', $tenant->id)
            ->whereKeyNot($subscription->id)
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Grace])
            ->orderByDesc('end_date')
            ->lockForUpdate()
            ->first();

        $days = $subscription->billing_cycle->days();
        $old = $subscription->only(['status', 'start_date', 'end_date']);

        // Decided by DATES (not the stored status), so the result is the same
        // whether or not the expiry scheduler has already run.
        $currentEnd = $current ? CarbonImmutable::parse($current->end_date) : null;
        $graceEnd = $currentEnd?->addDays($tenant->effectiveGraceDays());

        if ($current && $now->lessThan($currentEnd)) {
            // Early renewal: queue after the running period.
            $start = $currentEnd;
            $status = SubscriptionStatus::Scheduled;
        } elseif ($current && $now->lessThan($graceEnd)) {
            // Renewal during grace: continue from the old end date (grace days are not free).
            $start = $currentEnd;
            $status = SubscriptionStatus::Active;
        } else {
            // Fresh start or renewal after full expiry.
            $start = $now;
            $status = SubscriptionStatus::Active;
        }

        if ($current && $status === SubscriptionStatus::Active) {
            $previous = $current->status;
            $current->forceFill(['status' => SubscriptionStatus::Expired])->save();
            $this->history($current, 'expired', ['status' => $previous->value], ['status' => 'expired', 'reason' => 'renewed'], $by);
        }

        $subscription->forceFill([
            'status' => $status,
            'start_date' => $start,
            'end_date' => $start->addDays($days),
            'approved_by' => $by->id,
            'approved_at' => $now,
        ])->save();

        $this->history($subscription, $status === SubscriptionStatus::Scheduled ? 'scheduled' : 'activated', $old, $subscription->only(['status', 'start_date', 'end_date']), $by);
    }

    /** Add days to a running (or grace / scheduled) subscription. */
    public function extend(Subscription $subscription, int $days, PlatformUser $by, ?string $notes = null): Subscription
    {
        if ($days < 1 || $days > 3650) {
            throw new DomainException('Extension must be between 1 and 3650 days.', 'INVALID_EXTENSION');
        }

        return $this->mutate($subscription, [SubscriptionStatus::Active, SubscriptionStatus::Grace, SubscriptionStatus::Scheduled, SubscriptionStatus::Suspended], 'extended', $by, $notes,
            function (Subscription $s) use ($days): void {
                $end = CarbonImmutable::parse($s->end_date)->addDays($days);
                $s->end_date = $end;

                if ($s->status === SubscriptionStatus::Grace && $end->isFuture()) {
                    $s->status = SubscriptionStatus::Active;
                }
            });
    }

    public function suspend(Subscription $subscription, PlatformUser $by, string $reason): Subscription
    {
        return $this->mutate($subscription, [SubscriptionStatus::Active, SubscriptionStatus::Grace], 'suspended', $by, $reason,
            fn (Subscription $s) => $s->status = SubscriptionStatus::Suspended);
    }

    public function resume(Subscription $subscription, PlatformUser $by, ?string $notes = null): Subscription
    {
        return $this->mutate($subscription, [SubscriptionStatus::Suspended], 'resumed', $by, $notes,
            fn (Subscription $s) => $s->status = $this->statusByDates($s));
    }

    public function cancel(Subscription $subscription, PlatformUser $by, string $reason): Subscription
    {
        return $this->mutate($subscription, [SubscriptionStatus::PendingPayment, SubscriptionStatus::Scheduled, SubscriptionStatus::Active, SubscriptionStatus::Grace, SubscriptionStatus::Suspended], 'cancelled', $by, $reason,
            function (Subscription $s): void {
                $s->status = SubscriptionStatus::Cancelled;
                $s->cancelled_at = now();
            });
    }

    /**
     * Upgrade / downgrade: creates a new pending subscription on the new plan.
     * It takes effect when its payment is approved (scheduled after the
     * current period if one is running). A downgrade is refused while current
     * usage exceeds the new plan's limits.
     */
    public function changePlan(Tenant $tenant, SubscriptionPlan $plan, BillingCycle $cycle, PlatformUser $by): Subscription
    {
        $current = app(Access\TenantAccessService::class)->effectiveSubscription($tenant);

        $usage = app(PlanLimitService::class)->usage($tenant);
        foreach (['product_limit' => 'products', 'employee_limit' => 'employees'] as $limitKey => $usageKey) {
            $limit = $plan->{$limitKey};
            if ($limit !== null && $usage[$usageKey] > $limit) {
                throw new DomainException("Cannot switch to {$plan->name}: the business has {$usage[$usageKey]} active {$usageKey} but the plan allows {$limit}. Deactivate some first.", 'PLAN_LIMIT_EXCEEDED');
            }
        }

        $action = 'plan_change';
        if ($current) {
            $action = $this->annualPrice($plan, $cycle) >= $this->annualPrice($current->plan, $current->billing_cycle) ? 'upgrade' : 'downgrade';
        }

        return $this->createPending($tenant, $plan, $cycle, $by, $action);
    }

    /**
     * Scheduler job: moves subscriptions between states by date.
     * Access decisions do not depend on this having run (they use dates).
     *
     * @return array{activated:int, grace:int, expired:int}
     */
    public function processExpirations(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $counts = ['activated' => 0, 'grace' => 0, 'expired' => 0];

        TenantContext::bypass(function () use ($now, &$counts): void {
            // 1. Running periods that ended → grace or expired.
            Subscription::query()->with('tenant')->where('status', SubscriptionStatus::Active)->where('end_date', '<=', $now)
                ->get()->each(function (Subscription $s) use ($now, &$counts): void {
                    $graceEnd = CarbonImmutable::parse($s->end_date)->addDays($s->tenant->effectiveGraceDays());
                    $new = $now->lessThan($graceEnd) ? SubscriptionStatus::Grace : SubscriptionStatus::Expired;
                    $this->transition($s, $new, $new === SubscriptionStatus::Grace ? 'grace_started' : 'expired');
                    $counts[$new === SubscriptionStatus::Grace ? 'grace' : 'expired']++;
                });

            // 2. Grace periods that ended → expired.
            Subscription::query()->with('tenant')->where('status', SubscriptionStatus::Grace)
                ->get()->each(function (Subscription $s) use ($now, &$counts): void {
                    if ($now->greaterThanOrEqualTo(CarbonImmutable::parse($s->end_date)->addDays($s->tenant->effectiveGraceDays()))) {
                        $this->transition($s, SubscriptionStatus::Expired, 'expired');
                        $counts['expired']++;
                    }
                });

            // 3. Scheduled renewals whose start date arrived → active (previous one expires).
            Subscription::query()->where('status', SubscriptionStatus::Scheduled)->where('start_date', '<=', $now)
                ->get()->each(function (Subscription $s) use (&$counts): void {
                    Subscription::query()->where('tenant_id', $s->tenant_id)->whereKeyNot($s->id)
                        ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Grace])
                        ->get()->each(fn (Subscription $old) => $this->transition($old, SubscriptionStatus::Expired, 'expired'));
                    $this->transition($s, SubscriptionStatus::Active, 'activated');
                    $counts['activated']++;
                });
        });

        return $counts;
    }

    private function transition(Subscription $subscription, SubscriptionStatus $status, string $action): void
    {
        $old = $subscription->status;
        $subscription->forceFill(['status' => $status])->save();
        $this->history($subscription, $action, ['status' => $old->value], ['status' => $status->value], null, 'Automatic (scheduler)');
    }

    private function statusByDates(Subscription $subscription): SubscriptionStatus
    {
        $now = CarbonImmutable::now();

        if ($subscription->start_date && $now->lessThan($subscription->start_date)) {
            return SubscriptionStatus::Scheduled;
        }

        if ($now->lessThan($subscription->end_date)) {
            return SubscriptionStatus::Active;
        }

        $tenant = Tenant::query()->findOrFail($subscription->tenant_id);

        return $now->lessThan(CarbonImmutable::parse($subscription->end_date)->addDays($tenant->effectiveGraceDays()))
            ? SubscriptionStatus::Grace
            : SubscriptionStatus::Expired;
    }

    private function annualPrice(SubscriptionPlan $plan, BillingCycle $cycle): float
    {
        $price = (float) ($plan->priceFor($cycle) ?? 0);

        return $cycle === BillingCycle::Monthly ? $price * 12 : $price;
    }

    /**
     * @param  array<SubscriptionStatus>  $allowedFrom
     */
    private function mutate(Subscription $subscription, array $allowedFrom, string $action, PlatformUser $by, ?string $notes, callable $change): Subscription
    {
        return TenantContext::bypass(fn () => DB::transaction(function () use ($subscription, $allowedFrom, $action, $by, $notes, $change): Subscription {
            /** @var Subscription $locked */
            $locked = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            if (! in_array($locked->status, $allowedFrom, true)) {
                throw new DomainException("Cannot {$action} a subscription that is {$locked->status->getLabel()}.", 'INVALID_SUBSCRIPTION_STATE');
            }

            $old = $locked->only(['status', 'end_date']);
            $change($locked);
            $locked->save();

            $this->history($locked, $action, $old, $locked->only(['status', 'end_date']), $by, $notes);

            return $locked;
        }));
    }

    public function history(Subscription $subscription, string $action, ?array $old, ?array $new, ?PlatformUser $by, ?string $notes = null): void
    {
        TenantContext::bypass(function () use ($subscription, $action, $old, $new, $by, $notes): void {
            (new SubscriptionHistory)->forceFill([
                'tenant_id' => $subscription->tenant_id,
                'subscription_id' => $subscription->id,
                'action' => $action,
                'old_values' => $old,
                'new_values' => $new,
                'performed_by' => $by?->id,
                'notes' => $notes,
            ])->save();
        });
    }
}
