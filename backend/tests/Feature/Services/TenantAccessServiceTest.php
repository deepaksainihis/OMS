<?php

namespace Tests\Feature\Services;

use App\Enums\BillingCycle;
use App\Enums\RecordStatus;
use App\Enums\SubscriptionStatus;
use App\Exceptions\DomainException;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\Access\AccessDecision;
use App\Services\Access\TenantAccessService;
use App\Services\BusinessService;
use App\Services\SubscriptionService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class TenantAccessServiceTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private function access(Tenant $tenant, ?CarbonImmutable $at = null): AccessDecision
    {
        return app(TenantAccessService::class)->check($tenant->refresh(), $at);
    }

    private function subscriptionOf(Tenant $tenant): Subscription
    {
        return TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->latest('id')->firstOrFail());
    }

    public function test_new_business_is_pending_payment_until_approved(): void
    {
        $tenant = $this->createTenant('PEND', activate: false);
        $this->assertSame(AccessDecision::PENDING_PAYMENT, $this->access($tenant)->code);
        $this->assertFalse($this->access($tenant)->allowed);

        $this->approveLatestSubscription($tenant);
        $this->assertSame(AccessDecision::OK, $this->access($tenant)->code);
    }

    public function test_access_follows_dates_through_grace_to_expiry_even_without_the_scheduler(): void
    {
        $tenant = $this->createTenant('DATES', overrides: ['grace_days' => 5]);
        $end = CarbonImmutable::parse($this->subscriptionOf($tenant)->end_date);

        $this->assertSame(AccessDecision::OK, $this->access($tenant, $end->subMinute())->code);

        $grace = $this->access($tenant, $end->addDays(2));
        $this->assertSame(AccessDecision::GRACE, $grace->code);
        $this->assertTrue($grace->allowed);

        $expired = $this->access($tenant, $end->addDays(5)->addMinute());
        $this->assertSame(AccessDecision::EXPIRED, $expired->code);
        $this->assertFalse($expired->allowed);
    }

    public function test_zero_grace_days_blocks_immediately_after_end(): void
    {
        $tenant = $this->createTenant('NOGRACE', overrides: ['grace_days' => 0]);
        $end = CarbonImmutable::parse($this->subscriptionOf($tenant)->end_date);

        $this->assertSame(AccessDecision::EXPIRED, $this->access($tenant, $end->addMinute())->code);
    }

    public function test_manual_suspension_is_distinct_from_expiry_and_reversible(): void
    {
        $tenant = $this->createTenant('SUSP');

        app(BusinessService::class)->suspend($tenant, 'Policy violation', $this->superAdmin());
        $decision = $this->access($tenant);
        $this->assertSame(AccessDecision::TENANT_SUSPENDED, $decision->code);
        $this->assertStringContainsString('Policy violation', $decision->message);

        app(BusinessService::class)->reactivate($tenant->refresh(), $this->superAdmin());
        $this->assertSame(AccessDecision::OK, $this->access($tenant)->code);
    }

    public function test_subscription_suspend_and_resume(): void
    {
        $tenant = $this->createTenant('SUBSUSP');
        $service = app(SubscriptionService::class);

        $service->suspend($this->subscriptionOf($tenant), $this->superAdmin(), 'Chargeback');
        $this->assertSame(AccessDecision::SUBSCRIPTION_SUSPENDED, $this->access($tenant)->code);

        $service->resume($this->subscriptionOf($tenant), $this->superAdmin());
        $this->assertSame(SubscriptionStatus::Active, $this->subscriptionOf($tenant)->status);
        $this->assertSame(AccessDecision::OK, $this->access($tenant)->code);
    }

    public function test_extend_adds_days_and_cancel_blocks_access(): void
    {
        $tenant = $this->createTenant('EXT');
        $service = app(SubscriptionService::class);
        $before = CarbonImmutable::parse($this->subscriptionOf($tenant)->end_date);

        $service->extend($this->subscriptionOf($tenant), 10, $this->superAdmin(), 'Goodwill');
        $this->assertTrue(CarbonImmutable::parse($this->subscriptionOf($tenant)->end_date)->equalTo($before->addDays(10)));

        $service->cancel($this->subscriptionOf($tenant), $this->superAdmin(), 'Closed shop');
        $this->assertSame(AccessDecision::EXPIRED, $this->access($tenant)->code);

        $this->expectException(DomainException::class);
        $service->extend($this->subscriptionOf($tenant), 5, $this->superAdmin());
    }

    public function test_scheduler_moves_subscriptions_to_grace_expired_and_starts_scheduled_renewals(): void
    {
        $tenant = $this->createTenant('SCHED', overrides: ['grace_days' => 3]);
        $service = app(SubscriptionService::class);
        $current = $this->subscriptionOf($tenant);
        $end = CarbonImmutable::parse($current->end_date);

        $this->assertSame(['activated' => 0, 'grace' => 1, 'expired' => 0], $service->processExpirations($end->addDay()));
        $this->assertSame(SubscriptionStatus::Grace, $current->refresh()->status);

        $this->assertSame(['activated' => 0, 'grace' => 0, 'expired' => 1], $service->processExpirations($end->addDays(4)));
        $this->assertSame(SubscriptionStatus::Expired, $current->refresh()->status);

        // Data is never deleted on expiry.
        $this->assertTrue(Tenant::query()->whereKey($tenant->id)->exists());
    }

    public function test_scheduled_renewal_becomes_active_when_its_start_date_arrives(): void
    {
        $tenant = $this->createTenant('SCHED2');
        $service = app(SubscriptionService::class);
        $current = $this->subscriptionOf($tenant);

        $service->createPending($tenant, $this->plan(), BillingCycle::Monthly, $this->superAdmin(), 'renewal');
        $renewal = $this->approveLatestSubscription($tenant);
        $this->assertSame(SubscriptionStatus::Scheduled, $renewal->status);

        // Even before the scheduler runs, access uses the renewal once it has started.
        $afterSwitch = CarbonImmutable::parse($renewal->start_date)->addHour();
        $this->assertSame($renewal->id, $this->access($tenant, $afterSwitch)->subscription->id);

        $service->processExpirations($afterSwitch);
        $this->assertSame(SubscriptionStatus::Active, $renewal->refresh()->status);
        $this->assertSame(SubscriptionStatus::Expired, $current->refresh()->status);
    }

    public function test_downgrade_is_refused_when_usage_exceeds_new_limits(): void
    {
        $tenant = $this->createTenant('DOWN');
        TenantContext::runAs($tenant, function () {
            foreach (range(1, 3) as $i) {
                Product::query()->create(['sku' => "P{$i}", 'name' => "P{$i}", 'selling_price' => '1', 'status' => RecordStatus::Active]);
            }
        });
        $small = SubscriptionPlan::query()->create([
            'name' => 'Tiny', 'monthly_price' => '10', 'billing_cycle_options' => ['monthly'],
            'product_limit' => 2, 'employee_limit' => 1, 'features' => [], 'status' => RecordStatus::Active,
        ]);

        try {
            app(SubscriptionService::class)->changePlan($tenant, $small, BillingCycle::Monthly, $this->superAdmin());
            $this->fail('Downgrade should be refused.');
        } catch (DomainException $e) {
            $this->assertSame('PLAN_LIMIT_EXCEEDED', $e->errorCode);
        }

        $big = SubscriptionPlan::query()->create([
            'name' => 'Big', 'monthly_price' => '5000', 'billing_cycle_options' => ['monthly'],
            'product_limit' => null, 'employee_limit' => null, 'features' => [], 'status' => RecordStatus::Active,
        ]);
        $upgrade = app(SubscriptionService::class)->changePlan($tenant, $big, BillingCycle::Monthly, $this->superAdmin());
        $this->assertSame(SubscriptionStatus::PendingPayment, $upgrade->status);
        $this->assertSame('upgrade', TenantContext::bypass(fn () => $upgrade->history()->latest('id')->value('action')));
    }
}
