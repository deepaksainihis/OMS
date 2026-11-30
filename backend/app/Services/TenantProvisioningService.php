<?php

namespace App\Services;

use App\Enums\BillingCycle;
use App\Enums\RecordStatus;
use App\Enums\TaxMode;
use App\Enums\TenantStatus;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\PlatformUser;
use App\Models\SubscriptionPlan;
use App\Models\TaxRate;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Creates a business exactly as the spec requires (§4A "After creating a business"):
 *  1. tenant record (status pending)        4. subscription in Pending Payment
 *  2. owner account (+ default roles)       5. operations stay disabled until approval
 *  3. selected plan assigned
 * Plus tenant defaults: settings, walk-in customer, GST rates when applicable.
 */
class TenantProvisioningService
{
    public function __construct(
        private readonly PermissionCatalog $permissions,
        private readonly SubscriptionService $subscriptions,
    ) {}

    /**
     * @param  array  $business  tenants fields (business_name, business_code, owner_name, email, mobile, ...)
     * @param  array  $owner  ['username', 'password', optional 'email', 'mobile']
     */
    public function provision(
        array $business,
        array $owner,
        SubscriptionPlan $plan,
        BillingCycle $cycle,
        ?PlatformUser $by = null,
        bool $isDemo = false,
    ): Tenant {
        return DB::transaction(function () use ($business, $owner, $plan, $cycle, $by, $isDemo): Tenant {
            $tenant = new Tenant($business);
            $tenant->business_code = strtoupper(trim($business['business_code']));
            $tenant->forceFill(['status' => TenantStatus::Pending, 'is_demo' => $isDemo])->save();

            TenantContext::runAs($tenant, function () use ($tenant, $owner): void {
                foreach (config('oms.tenant_defaults') as $key => $value) {
                    TenantSetting::put($key, $value);
                }

                $this->permissions->createDefaultRoles();

                $user = new User([
                    'name' => $tenant->owner_name,
                    'username' => $owner['username'],
                    'email' => $owner['email'] ?? $tenant->email,
                    'mobile' => $owner['mobile'] ?? $tenant->mobile,
                    'password' => $owner['password'],
                    'status' => RecordStatus::Active,
                ]);
                $user->forceFill(['is_owner' => true])->save();
                $user->assignRole('owner');

                $walkIn = new Customer(['name' => 'Walk-in Customer', 'status' => RecordStatus::Active]);
                $walkIn->forceFill(['is_walk_in' => true])->save();

                if ($tenant->tax_mode === TaxMode::GstIndia) {
                    foreach (['0', '5', '12', '18', '28'] as $rate) {
                        TaxRate::query()->create(['name' => "GST {$rate}%", 'rate' => $rate, 'status' => RecordStatus::Active]);
                    }
                }
            });

            $this->subscriptions->createPending($tenant, $plan, $cycle, $by);

            TenantContext::bypass(fn () => (new ActivityLog)->forceFill([
                'tenant_id' => $tenant->id,
                'platform_user_id' => $by?->id,
                'action' => 'business.created',
                'entity_type' => 'tenant',
                'entity_id' => $tenant->id,
                'details' => ['plan' => $plan->name, 'billing_cycle' => $cycle->value],
            ])->save());

            return $tenant;
        });
    }
}
