<?php

namespace Tests\Feature\Services;

use App\Enums\BillingCycle;
use App\Enums\PlatformRole;
use App\Enums\RecordStatus;
use App\Enums\SubscriptionPaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\PlatformUser;
use App\Models\Subscription;
use App\Models\SubscriptionHistory;
use App\Services\SubscriptionService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class SubscriptionServiceTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_provisioning_creates_pending_business_owner_roles_and_subscription(): void
    {
        $tenant = $this->createTenant('NEWBIZ', activate: false);

        $this->assertSame(TenantStatus::Pending, $tenant->status);

        $owner = $this->ownerOf($tenant);
        TenantContext::runAs($tenant, function () use ($owner) {
            $this->assertTrue($owner->hasRole('owner'));
            $this->assertTrue($owner->can('settings.manage'));
            $this->assertSame(1, Customer::query()->where('is_walk_in', true)->count());
        });

        $subscription = TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->sole());
        $this->assertSame(SubscriptionStatus::PendingPayment, $subscription->status);
        $this->assertNull($subscription->start_date);
        $this->assertSame(100, $subscription->limit('product_limit'));
    }

    public function test_approving_payment_activates_subscription_and_business(): void
    {
        $tenant = $this->createTenant('ACT', activate: false, cycle: BillingCycle::Yearly);

        $subscription = $this->approveLatestSubscription($tenant);

        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame(365, (int) round($subscription->start_date->diffInDays($subscription->end_date)));
        $this->assertSame(TenantStatus::Active, $tenant->refresh()->status);
        $this->assertSame(
            ['assigned', 'payment_recorded', 'activated', 'payment_approved'],
            TenantContext::bypass(fn () => SubscriptionHistory::query()->where('tenant_id', $tenant->id)->orderBy('id')->pluck('action')->all()),
        );
    }

    public function test_non_super_admin_cannot_approve_payments(): void
    {
        $tenant = $this->createTenant('NOAPP', activate: false);
        $support = PlatformUser::query()->create(['name' => 'Support', 'email' => 'support@test.local', 'password' => 'x', 'role' => PlatformRole::Admin, 'status' => RecordStatus::Active]);
        $service = app(SubscriptionService::class);
        $subscription = TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->sole());
        $payment = $service->recordPayment($subscription, ['amount' => '999', 'payment_method' => 'cash', 'payment_date' => now()->toDateString()], $support);

        $this->expectException(DomainException::class);
        $service->approvePayment($payment, $support);
    }

    public function test_a_payment_cannot_be_approved_twice(): void
    {
        $tenant = $this->createTenant('TWICE', activate: false);
        $service = app(SubscriptionService::class);
        $subscription = TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->sole());
        $payment = $service->recordPayment($subscription, ['amount' => '999', 'payment_method' => SubscriptionPaymentMethod::Upi, 'payment_date' => now()->toDateString()], $this->superAdmin());
        $service->approvePayment($payment, $this->superAdmin());

        $this->expectException(DomainException::class);
        $service->approvePayment($payment, $this->superAdmin());
    }

    public function test_early_renewal_is_scheduled_to_start_when_current_period_ends(): void
    {
        $tenant = $this->createTenant('RENEW');
        $current = TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->sole());

        app(SubscriptionService::class)->createPending($tenant, $this->plan(), BillingCycle::Monthly, $this->superAdmin(), 'renewal');
        $renewal = $this->approveLatestSubscription($tenant);

        $this->assertSame(SubscriptionStatus::Scheduled, $renewal->status);
        $this->assertTrue($renewal->start_date->equalTo($current->end_date));
        $this->assertSame(SubscriptionStatus::Active, $current->refresh()->status);
    }

    public function test_renewal_during_grace_starts_from_the_old_end_date(): void
    {
        $tenant = $this->createTenant('GRACE');
        $current = TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->sole());
        $oldEnd = CarbonImmutable::now()->subDays(3)->startOfSecond();
        TenantContext::bypass(fn () => $current->forceFill(['status' => SubscriptionStatus::Grace, 'end_date' => $oldEnd])->save());

        app(SubscriptionService::class)->createPending($tenant, $this->plan(), BillingCycle::Monthly, $this->superAdmin(), 'renewal');
        $renewal = $this->approveLatestSubscription($tenant);

        $this->assertSame(SubscriptionStatus::Active, $renewal->status);
        $this->assertTrue($renewal->start_date->equalTo($oldEnd));
        $this->assertTrue($renewal->end_date->equalTo($oldEnd->addDays(30)));
        $this->assertSame(SubscriptionStatus::Expired, $current->refresh()->status);
    }

    public function test_subscription_history_is_append_only(): void
    {
        $tenant = $this->createTenant('HIST');
        $row = TenantContext::bypass(fn () => SubscriptionHistory::query()->where('tenant_id', $tenant->id)->first());

        $this->expectException(\LogicException::class);
        TenantContext::bypass(fn () => $row->delete());
    }
}
