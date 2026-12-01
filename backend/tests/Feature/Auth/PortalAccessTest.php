<?php

namespace Tests\Feature\Auth;

use App\Enums\RecordStatus;
use App\Filament\Business\Pages\Auth\Login as BusinessLogin;
use App\Models\User;
use App\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class PortalAccessTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('business'));
    }

    private function attempt(string $code, string $login, string $password = 'secret-pass')
    {
        return Livewire::test(BusinessLogin::class)
            ->set('data.business_code', $code)
            ->set('data.login', $login)
            ->set('data.password', $password)
            ->call('authenticate');
    }

    public function test_owner_logs_in_with_business_code_and_username_email_or_mobile(): void
    {
        $tenant = $this->createTenant('SHOPA');
        $owner = $this->ownerOf($tenant);

        foreach (['owner', $owner->email, $owner->mobile] as $identifier) {
            $this->attempt('shopa', $identifier)->assertHasNoErrors();
            $this->assertAuthenticatedAs($owner, 'web');
            auth('web')->logout();
        }
    }

    public function test_same_username_in_another_business_is_not_matched(): void
    {
        $this->createTenant('SHOPA');
        $b = $this->createTenant('SHOPB');
        TenantContext::runAs($b, fn () => $this->ownerOf($b)->forceFill(['password' => 'other-pass'])->save());

        // "owner" + SHOPA's password with SHOPB's code must fail.
        $this->attempt('SHOPB', 'owner', 'secret-pass')->assertHasErrors(['data.login']);
        $this->assertGuest('web');
    }

    public function test_unknown_business_code_gives_generic_failure(): void
    {
        $this->createTenant('SHOPA');

        $this->attempt('NOPE', 'owner')->assertHasErrors(['data.login']);
        $this->assertGuest('web');
    }

    public function test_inactive_and_guest_users_cannot_use_the_portal(): void
    {
        $tenant = $this->createTenant('SHOPA');

        TenantContext::runAs($tenant, function () {
            $inactive = new User(['name' => 'Ex', 'username' => 'ex', 'password' => 'secret-pass', 'status' => RecordStatus::Inactive]);
            $inactive->save();
            $guest = new User(['name' => 'Guest', 'username' => 'guest', 'password' => 'secret-pass', 'status' => RecordStatus::Active]);
            $guest->forceFill(['is_guest' => true])->save();
        });

        $this->attempt('SHOPA', 'ex')->assertHasErrors(['data.login']);
        $this->attempt('SHOPA', 'guest')->assertHasErrors(['data.login']);
        $this->assertGuest('web');
    }

    public function test_business_dashboard_resolves_the_users_own_tenant(): void
    {
        $tenant = $this->createTenant('SHOPA');

        $this->actingAs($this->ownerOf($tenant), 'web')
            ->get('/business')
            ->assertOk()
            ->assertSee('Business SHOPA');
    }

    public function test_tenant_user_cannot_reach_the_super_admin_portal(): void
    {
        $tenant = $this->createTenant('SHOPA');

        $this->actingAs($this->ownerOf($tenant), 'web')
            ->get('/admin')
            ->assertRedirect('/admin/login');
    }

    public function test_super_admin_login_form_accepts_only_platform_users(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = $this->superAdmin();
        $owner = $this->ownerOf($this->createTenant('SHOPA'));

        Livewire::test(\Filament\Auth\Pages\Login::class)
            ->set('data.email', $admin->email)->set('data.password', 'wrong-password')
            ->call('authenticate')->assertHasErrors(['data.email']);
        $this->assertGuest('platform');

        // A business owner's email is not a platform account.
        Livewire::test(\Filament\Auth\Pages\Login::class)
            ->set('data.email', $owner->email)->set('data.password', 'secret-pass')
            ->call('authenticate')->assertHasErrors(['data.email']);
        $this->assertGuest('platform');

        Livewire::test(\Filament\Auth\Pages\Login::class)
            ->set('data.email', $admin->email)->set('data.password', 'secret-pass')
            ->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($admin, 'platform');
    }

    public function test_super_admin_reaches_admin_portal_but_not_business_portal(): void
    {
        $this->actingAs($this->superAdmin(), 'platform')->get('/admin')->assertOk();

        $this->actingAs($this->superAdmin(), 'platform')->get('/business')->assertRedirect('/business/login');
    }
}
