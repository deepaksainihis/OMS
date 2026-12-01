<?php

namespace Tests\Feature\Auth;

use App\Models\Subscription;
use App\Services\BusinessService;
use App\Services\SubscriptionService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

/** Lifecycle steps 10–13: suspension blocks the business, reactivation / renewal restores it. */
class BusinessAccessEnforcementTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_suspended_business_is_redirected_to_restricted_page_and_restored_on_reactivation(): void
    {
        $tenant = $this->createTenant('SHOP');
        $owner = $this->ownerOf($tenant);

        $this->actingAs($owner, 'web')->get('/business')->assertOk();

        app(BusinessService::class)->suspend($tenant, 'Pending KYC', $this->superAdmin());

        $this->actingAs($owner, 'web')->get('/business')->assertRedirect('/business/access-blocked');
        $this->actingAs($owner, 'web')->get('/business/access-blocked')->assertOk()
            ->assertSee('Business suspended')->assertSee('Pending KYC');

        app(BusinessService::class)->reactivate($tenant->refresh(), $this->superAdmin());

        $this->actingAs($owner, 'web')->get('/business')->assertOk();
    }

    public function test_unpaid_business_sees_pending_payment_page(): void
    {
        $tenant = $this->createTenant('UNPAID', activate: false);

        $this->actingAs($this->ownerOf($tenant), 'web')->get('/business')->assertRedirect('/business/access-blocked');
        $this->actingAs($this->ownerOf($tenant), 'web')->get('/business/access-blocked')->assertSee('Awaiting payment approval');
    }

    public function test_grace_period_shows_banner_and_expiry_blocks_until_renewal(): void
    {
        $tenant = $this->createTenant('LATE', overrides: ['grace_days' => 3]);
        $owner = $this->ownerOf($tenant);
        $subscription = TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->sole());

        // Ended yesterday → grace: still allowed, with a renewal banner.
        TenantContext::bypass(fn () => $subscription->forceFill(['end_date' => now()->subDay()])->save());
        $this->actingAs($owner, 'web')->get('/business')->assertOk()->assertSee('Renewal due');

        // Grace over → blocked.
        TenantContext::bypass(fn () => $subscription->forceFill(['end_date' => now()->subDays(4)])->save());
        $this->actingAs($owner, 'web')->get('/business')->assertRedirect('/business/access-blocked');

        // Super Admin approves a renewal → access restored for the new period.
        app(SubscriptionService::class)->createPending($tenant, $this->plan(), \App\Enums\BillingCycle::Monthly, $this->superAdmin(), 'renewal');
        $this->approveLatestSubscription($tenant);
        $this->actingAs($owner, 'web')->get('/business')->assertOk()->assertDontSee('Renewal due');
    }
}
