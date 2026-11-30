<?php

namespace Tests\Concerns;

use App\Enums\BillingCycle;
use App\Enums\PlatformRole;
use App\Enums\RecordStatus;
use App\Enums\SubscriptionPaymentMethod;
use App\Models\PlatformUser;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Services\TenantProvisioningService;
use App\Tenancy\TenantContext;

trait CreatesTenants
{
    protected ?PlatformUser $superAdmin = null;

    protected function superAdmin(): PlatformUser
    {
        return $this->superAdmin ??= PlatformUser::query()->create([
            'name' => 'Super Admin',
            'email' => 'super@test.local',
            'password' => 'secret-pass',
            'role' => PlatformRole::SuperAdmin,
            'status' => RecordStatus::Active,
        ]);
    }

    protected function plan(BillingCycle $cycle = BillingCycle::Monthly): SubscriptionPlan
    {
        return SubscriptionPlan::query()->firstOrCreate(['name' => "Test {$cycle->value}"], [
            'monthly_price' => '999',
            'yearly_price' => '9999',
            'billing_cycle_options' => ['monthly', 'yearly'],
            'product_limit' => 100,
            'employee_limit' => 5,
            'features' => ['inventory' => true, 'invoice' => true, 'excel_export' => true, 'guest_mode' => true],
            'status' => RecordStatus::Active,
        ]);
    }

    /** Provision a business; optionally approve its first payment (→ active). */
    protected function createTenant(string $code, bool $activate = true, array $overrides = [], BillingCycle $cycle = BillingCycle::Monthly): Tenant
    {
        $tenant = app(TenantProvisioningService::class)->provision(array_merge([
            'business_name' => "Business {$code}",
            'business_code' => $code,
            'owner_name' => "Owner {$code}",
            'email' => strtolower($code).'@test.local',
            'mobile' => '90000'.str_pad((string) crc32($code) % 100000, 5, '0'),
            'currency_code' => 'INR',
            'tax_mode' => 'none',
        ], $overrides), ['username' => 'owner', 'password' => 'secret-pass'], $this->plan($cycle), $cycle, $this->superAdmin());

        if ($activate) {
            $this->approveLatestSubscription($tenant);
        }

        return $tenant->refresh();
    }

    protected function approveLatestSubscription(Tenant $tenant): Subscription
    {
        $service = app(SubscriptionService::class);
        $subscription = TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->latest('id')->firstOrFail());

        $payment = $service->recordPayment($subscription, [
            'amount' => $subscription->price,
            'payment_method' => SubscriptionPaymentMethod::BankTransfer,
            'payment_date' => now()->toDateString(),
        ], $this->superAdmin());

        return $service->approvePayment($payment, $this->superAdmin());
    }

    protected function ownerOf(Tenant $tenant): User
    {
        return TenantContext::bypass(fn () => User::query()->where('tenant_id', $tenant->id)->where('is_owner', true)->firstOrFail());
    }
}
