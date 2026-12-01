<?php

namespace App\Services;

use App\Enums\TenantStatus;
use App\Exceptions\DomainException;
use App\Models\PlatformUser;
use App\Models\Subscription;
use App\Models\SubscriptionHistory;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantScope;
use Illuminate\Support\Facades\DB;

/**
 * Manual business suspension / reactivation by the Super Admin.
 * Kept separate from subscription expiry: a suspended business is blocked
 * even with a valid subscription, and its data is never deleted.
 */
class BusinessService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function suspend(Tenant $tenant, string $reason, PlatformUser $by): Tenant
    {
        if ($tenant->status === TenantStatus::Suspended) {
            throw new DomainException('Business is already suspended.', 'INVALID_TENANT_STATE');
        }

        return DB::transaction(function () use ($tenant, $reason, $by): Tenant {
            $old = $tenant->status;
            $tenant->forceFill(['status' => TenantStatus::Suspended, 'suspended_at' => now(), 'suspension_reason' => $reason])->save();

            $this->record($tenant, 'business_suspended', ['status' => $old->value], ['status' => 'suspended', 'reason' => $reason], $by);
            $this->logger->log('business.suspended', $tenant, ['reason' => $reason], $tenant->id, $by);

            return $tenant;
        });
    }

    public function reactivate(Tenant $tenant, PlatformUser $by): Tenant
    {
        if ($tenant->status !== TenantStatus::Suspended) {
            throw new DomainException('Only suspended businesses can be reactivated.', 'INVALID_TENANT_STATE');
        }

        return DB::transaction(function () use ($tenant, $by): Tenant {
            // A business that never had an approved subscription goes back to "pending".
            $everActivated = Subscription::query()->withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenant->id)->whereNotNull('approved_at')->exists();
            $new = $everActivated ? TenantStatus::Active : TenantStatus::Pending;

            $tenant->forceFill(['status' => $new, 'suspended_at' => null, 'suspension_reason' => null])->save();

            $this->record($tenant, 'business_reactivated', ['status' => 'suspended'], ['status' => $new->value], $by);
            $this->logger->log('business.reactivated', $tenant, [], $tenant->id, $by);

            return $tenant;
        });
    }

    private function record(Tenant $tenant, string $action, array $old, array $new, PlatformUser $by): void
    {
        TenantContext::bypass(fn () => (new SubscriptionHistory)->forceFill([
            'tenant_id' => $tenant->id,
            'subscription_id' => null,
            'action' => $action,
            'old_values' => $old,
            'new_values' => $new,
            'performed_by' => $by->id,
        ])->save());
    }
}
