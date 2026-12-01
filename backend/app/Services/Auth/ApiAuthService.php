<?php

namespace App\Services\Auth;

use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Services\ActivityLogger;
use App\Services\PlanLimitService;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantScope;
use Illuminate\Support\Facades\Hash;

/**
 * Token login for the common Android app.
 *
 * The business is identified by its code; the user is then looked up ONLY
 * inside that business. Wrong code / identifier / password all return the
 * same generic error. Tokens carry no tenant information — every API request
 * re-resolves the tenant from the token's user (ResolveTenant).
 */
class ApiAuthService
{
    public const EMPLOYEE_TOKEN_DAYS = 30;

    /** Hash of a random throw-away password: checked when the user doesn't exist, so timing is similar. */
    private const DUMMY_HASH = '$2y$12$zqKBWhP2GOf.8HOE.Jw.N./leJeeaBg9JmxH92/2pme7ydZyLlWOm';

    public function __construct(
        private readonly TenantAccessService $access,
        private readonly ActivityLogger $logger,
    ) {}

    /** @return array{token: string, user: User, tenant: Tenant, expires_at: \DateTimeInterface} */
    public function login(string $businessCode, string $login, string $password, string $deviceName): array
    {
        $tenant = $this->tenant($businessCode);
        $login = trim($login);

        $user = $tenant ? User::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('is_guest', false)
            ->where(fn ($q) => $q->where('username', $login)->orWhere('email', $login)->orWhere('mobile', $login))
            ->first() : null;

        // Constant-ish work whether or not the user exists (no account enumeration).
        $valid = Hash::check($password, $user?->password ?? self::DUMMY_HASH);

        if (! $tenant || ! $user || ! $valid) {
            throw new DomainException('Invalid business code, login or password.', 'INVALID_CREDENTIALS', 401);
        }

        return $this->issue($tenant, $user, $deviceName, now()->addDays(self::EMPLOYEE_TOKEN_DAYS));
    }

    /** Guest mode: shared guest account of the business, PIN instead of password; token valid until end of day. */
    public function guestLogin(string $businessCode, string $pin, string $deviceName): array
    {
        $tenant = $this->tenant($businessCode);

        $guest = $tenant ? User::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)->where('is_guest', true)->first() : null;

        $enabled = $tenant && TenantContext::runAs($tenant, fn () => TenantSetting::bool('guest_mode')
            && app(PlanLimitService::class)->hasFeature($tenant, 'guest_mode'));

        if (! $guest || ! $enabled || ! $guest->pin || ! Hash::check($pin, $guest->pin)) {
            throw new DomainException('Guest login is not available or the PIN is wrong.', 'INVALID_CREDENTIALS', 401);
        }

        $timezone = $tenant->timezone ?? \App\Models\PlatformSetting::get('platform_timezone', 'UTC');

        return $this->issue($tenant, $guest, $deviceName, now($timezone)->endOfDay());
    }

    private function tenant(string $businessCode): ?Tenant
    {
        return Tenant::query()->where('business_code', strtoupper(trim($businessCode)))->first();
    }

    private function issue(Tenant $tenant, User $user, string $deviceName, \DateTimeInterface $expiresAt): array
    {
        if ($user->status !== RecordStatus::Active) {
            throw new DomainException('Your account is inactive. Please contact your business owner.', 'USER_INACTIVE', 403);
        }

        $decision = $this->access->check($tenant);
        if (! $decision->allowed) {
            throw new DomainException($decision->message, $decision->code, 403);
        }

        $token = $user->createToken(mb_substr($deviceName, 0, 100), ['*'], $expiresAt);
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        TenantContext::runAs($tenant, fn () => $this->logger->log('auth.app_login', $user, ['device' => $deviceName, 'guest' => $user->is_guest], $tenant->id, $user));

        return ['token' => $token->plainTextToken, 'user' => $user, 'tenant' => $tenant, 'expires_at' => $expiresAt];
    }
}
