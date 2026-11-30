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

        if ($current && $current->status === SubscriptionStatus::Active && $current->end_date->isFuture()) {
            $start = CarbonImmutable::parse($current->end_date);
            $status = SubscriptionStatus::Scheduled;
        } elseif ($current && $current->status === SubscriptionStatus::Grace) {
            $start = CarbonImmutable::parse($current->end_date);
            $status = SubscriptionStatus::Active;
            $current->forceFill(['status' => SubscriptionStatus::Expired])->save();
            $this->history($current, 'expired', ['status' => 'grace'], ['status' => 'expired', 'reason' => 'renewed'], $by);
        } else {
            $start = $now;
            $status = SubscriptionStatus::Active;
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
