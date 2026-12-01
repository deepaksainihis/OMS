<?php

namespace Tests\Feature\Admin;

use App\Enums\PlatformRole;
use App\Enums\RecordStatus;
use App\Enums\SubscriptionPaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Filament\Admin\Pages\PlatformSettings;
use App\Filament\Admin\Resources\SubscriptionPayments\Pages\ListSubscriptionPayments;
use App\Filament\Admin\Resources\SubscriptionPlans\Pages\CreateSubscriptionPlan;
use App\Filament\Admin\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Admin\Resources\Tenants\Pages\ViewTenant;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\ActivityLogger;
use App\Services\SubscriptionService;
use App\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class SuperAdminPortalTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->superAdmin(), 'platform');
        TenantContext::enterPlatformMode(); // what EnterPlatformContext does for real requests
    }

    public function test_all_admin_pages_render(): void
    {
        $tenant = $this->createTenant('PAGES');
        $subscription = TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->first());
        $plan = SubscriptionPlan::query()->first();
        // A platform-level row (tenant_id null), exactly as the first production login created.
        app(ActivityLogger::class)->log('auth.login.platform', actor: $this->superAdmin());

        foreach ([
            '/admin', '/admin/businesses', '/admin/businesses/create', "/admin/businesses/{$tenant->id}", "/admin/businesses/{$tenant->id}/edit",
            '/admin/subscription-plans', '/admin/subscription-plans/create', "/admin/subscription-plans/{$plan->id}",
            '/admin/subscriptions', "/admin/subscriptions/{$subscription->id}",
            '/admin/payments', '/admin/payments/create', '/admin/platform-settings', '/admin/app-releases',
            '/admin/activity-log', '/admin/system-health',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_register_business_creates_pending_tenant_owner_and_subscription(): void
    {
        $plan = $this->plan();

        Livewire::test(CreateTenant::class)
            ->fillForm([
                'business_name' => 'Fresh Mart', 'business_code' => 'fresh-mart', 'owner_name' => 'Asha Rao',
                'email' => 'asha@fresh.test', 'mobile' => '9811111111', 'currency_code' => 'INR', 'tax_mode' => 'gst_india',
                'owner_username' => 'asha', 'owner_password' => 'Secret@123', 'owner_password_confirmation' => 'Secret@123',
                'plan_id' => $plan->id, 'billing_cycle' => 'monthly',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $tenant = Tenant::query()->where('business_code', 'FRESH-MART')->sole();
        $this->assertSame(TenantStatus::Pending, $tenant->status);
        $this->assertSame('asha', $this->ownerOf($tenant)->username);
        $this->assertSame(SubscriptionStatus::PendingPayment, TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->sole()->status));
    }

    public function test_business_code_must_be_unique(): void
    {
        $this->createTenant('TAKEN');

        Livewire::test(CreateTenant::class)
            ->fillForm(['business_name' => 'X', 'business_code' => 'TAKEN', 'owner_name' => 'X', 'email' => 'x@x.test', 'mobile' => '1',
                'owner_username' => 'x', 'owner_password' => 'Secret@123', 'owner_password_confirmation' => 'Secret@123',
                'plan_id' => $this->plan()->id, 'billing_cycle' => 'monthly'])
            ->call('create')
            ->assertHasFormErrors(['business_code' => 'unique']);
    }

    public function test_super_admin_approves_payment_from_the_payments_list(): void
    {
        $tenant = $this->createTenant('APPRV', activate: false);
        $subscription = TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->sole());
        $payment = app(SubscriptionService::class)->recordPayment($subscription,
            ['amount' => '999', 'payment_method' => 'upi', 'payment_reference' => 'UPI-1', 'payment_date' => now()->toDateString()], $this->superAdmin());

        Livewire::test(ListSubscriptionPayments::class)
            ->assertCanSeeTableRecords([$payment])
            ->callTableAction('approvePayment', $payment);

        $this->assertSame(SubscriptionPaymentStatus::Approved, $payment->refresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $subscription->refresh()->status);
        $this->assertSame(TenantStatus::Active, $tenant->refresh()->status);
    }

    public function test_support_admin_cannot_approve_or_open_platform_settings(): void
    {
        $support = PlatformUser::query()->create(['name' => 'Support', 'email' => 'sup@test.local', 'password' => 'x', 'role' => PlatformRole::Admin, 'status' => RecordStatus::Active]);
        $tenant = $this->createTenant('SUPP', activate: false);
        $subscription = TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->sole());
        $payment = app(SubscriptionService::class)->recordPayment($subscription,
            ['amount' => '999', 'payment_method' => 'cash', 'payment_date' => now()->toDateString()], $support);

        $this->actingAs($support, 'platform');

        Livewire::test(ListSubscriptionPayments::class)->assertTableActionHidden('approvePayment', $payment);
        $this->get('/admin/platform-settings')->assertForbidden();
        $this->assertSame(SubscriptionPaymentStatus::Pending, $payment->refresh()->status);
    }

    public function test_suspend_and_reactivate_business_from_its_page(): void
    {
        $tenant = $this->createTenant('SUSPUI');

        Livewire::test(ViewTenant::class, ['record' => $tenant->getRouteKey()])
            ->callAction('suspendBusiness', ['reason' => 'Unpaid dues'])
            ->assertHasNoActionErrors();
        $this->assertSame(TenantStatus::Suspended, $tenant->refresh()->status);

        Livewire::test(ViewTenant::class, ['record' => $tenant->getRouteKey()])
            ->callAction('reactivateBusiness');
        $this->assertSame(TenantStatus::Active, $tenant->refresh()->status);
    }

    public function test_create_plan_with_configurable_limits_and_features(): void
    {
        Livewire::test(CreateSubscriptionPlan::class)
            ->fillForm([
                'name' => 'Starter', 'status' => 'active', 'billing_cycle_options' => ['monthly'],
                'monthly_price' => '499', 'product_limit' => 100, 'employee_limit' => null,
                'features' => ['inventory' => true, 'invoice' => true, 'excel_export' => false, 'product_import' => false, 'guest_mode' => false],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $plan = SubscriptionPlan::query()->where('name', 'Starter')->sole();
        $this->assertSame(100, $plan->product_limit);
        $this->assertNull($plan->employee_limit);
        $this->assertNull($plan->yearly_price);
        $this->assertFalse($plan->hasFeature('excel_export'));
    }

    public function test_platform_settings_are_saved(): void
    {
        Livewire::test(PlatformSettings::class)
            ->fillForm(['default_grace_days' => 10, 'platform_currency' => 'INR', 'platform_timezone' => 'Asia/Kolkata'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('10', PlatformSetting::get('default_grace_days'));
    }
}
