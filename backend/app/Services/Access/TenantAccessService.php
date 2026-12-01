<?php

namespace App\Services\Access;

use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Central decision on whether a business may perform protected operations
 * (spec §8). Evaluated from DATES on every request, so access ends on time
 * even if the expiry scheduler has not run yet.
 *
 * Order of checks:
 *  1. Manual suspension (always wins; distinct from expiry)
 *  2. Never activated → pending payment
 *  3. Subscription suspended by the Super Admin
 *  4. Within period → OK; within grace → allowed with warning; else expired
 */
class TenantAccessService
{
    public function check(Tenant $tenant, ?CarbonInterface $now = null): AccessDecision
    {
        $now = CarbonImmutable::instance($now ?? now());

        if ($tenant->status === TenantStatus::Suspended) {
            return new AccessDecision(false, AccessDecision::TENANT_SUSPENDED,
                'This business has been suspended by the platform administrator.'.($tenant->suspension_reason ? " Reason: {$tenant->suspension_reason}" : ''));
        }

        $subscription = $this->effectiveSubscription($tenant, $now);

        if ($subscription === null) {
            $everActivated = $this->subscriptions($tenant)->whereNotNull('approved_at')->exists();

            return $everActivated || $tenant->status === TenantStatus::Active
                ? new AccessDecision(false, AccessDecision::EXPIRED, 'Your subscription has expired. Please renew to continue.')
                : new AccessDecision(false, AccessDecision::PENDING_PAYMENT, 'Your subscription is awaiting payment approval.');
        }

        if ($subscription->status === SubscriptionStatus::Suspended) {
            return new AccessDecision(false, AccessDecision::SUBSCRIPTION_SUSPENDED,
                'Your subscription has been suspended. Please contact the platform administrator.', $subscription);
        }

        if ($now->lessThan($subscription->end_date)) {
            return new AccessDecision(true, AccessDecision::OK, 'Active', $subscription);
        }

        $graceEndsAt = CarbonImmutable::parse($subscription->end_date)->addDays($tenant->effectiveGraceDays());

        if ($now->lessThan($graceEndsAt)) {
            return new AccessDecision(true, AccessDecision::GRACE,
                'Your subscription expired on '.$subscription->end_date->format('d M Y').'. Access stops on '.$graceEndsAt->format('d M Y').' unless renewed.',
                $subscription, $graceEndsAt);
        }

        return new AccessDecision(false, AccessDecision::EXPIRED, 'Your subscription has expired. Please renew to continue.', $subscription);
    }

    /**
     * The subscription that covers "now": started, not cancelled/expired/pending.
     * A scheduled renewal whose start date has passed counts as active.
     */
    public function effectiveSubscription(Tenant $tenant, ?CarbonInterface $now = null): ?Subscription
    {
        $now ??= now();

        return $this->subscriptions($tenant)
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Grace, SubscriptionStatus::Scheduled, SubscriptionStatus::Suspended])
            ->whereNotNull('start_date')
            ->where('start_date', '<=', $now)
            ->orderByDesc('end_date')
            ->first();
    }

    private function subscriptions(Tenant $tenant)
    {
        return Subscription::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id);
    }
}
