<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Closure;

/**
 * Request-scoped holder of the current tenant.
 *
 * The tenant is ONLY ever set from the authenticated user's database record
 * (ResolveTenant middleware) or explicitly by trusted server code (seeders,
 * console commands, platform services via runAs()). It is never read from
 * request input, headers or client storage.
 *
 * Modes:
 *  - tenant mode   : a tenant is set → all tenant models are filtered by it.
 *  - bypass mode   : platform (Super Admin) / system code → no tenant filter.
 *  - neither       : any tenant-model query FAILS CLOSED (exception).
 *
 * Registered as a scoped singleton, so state never leaks between requests.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    private bool $platformMode = false;

    private int $bypassDepth = 0;

    private static function state(): self
    {
        return app(self::class);
    }

    public static function set(Tenant $tenant): void
    {
        $state = self::state();
        $state->tenant = $tenant;
        setPermissionsTeamId($tenant->getKey());
    }

    public static function clear(): void
    {
        $state = self::state();
        $state->tenant = null;
        $state->platformMode = false;
        $state->bypassDepth = 0;
        setPermissionsTeamId(null);
    }

    public static function tenant(): ?Tenant
    {
        return self::state()->tenant;
    }

    public static function id(): ?int
    {
        return self::state()->tenant?->getKey();
    }

    public static function hasTenant(): bool
    {
        return self::state()->tenant !== null;
    }

    /** Marks the whole request as platform (Super Admin) context. */
    public static function enterPlatformMode(): void
    {
        self::state()->platformMode = true;
    }

    public static function isBypassed(): bool
    {
        $state = self::state();

        return $state->platformMode || $state->bypassDepth > 0;
    }

    /**
     * Run trusted platform/system code without the tenant filter.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function bypass(Closure $callback): mixed
    {
        $state = self::state();
        $state->bypassDepth++;

        try {
            return $callback();
        } finally {
            $state->bypassDepth--;
        }
    }

    /**
     * Run code as a specific tenant (seeders, console jobs, platform services
     * that must create tenant-owned records). Scoping is fully enforced inside
     * the callback, even if called from bypass/platform mode.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function runAs(Tenant $tenant, Closure $callback): mixed
    {
        $state = self::state();
        $previous = [$state->tenant, $state->platformMode, $state->bypassDepth];

        $state->tenant = $tenant;
        $state->platformMode = false;
        $state->bypassDepth = 0;
        setPermissionsTeamId($tenant->getKey());

        try {
            return $callback();
        } finally {
            [$state->tenant, $state->platformMode, $state->bypassDepth] = $previous;
            setPermissionsTeamId($state->tenant?->getKey());
        }
    }
}
