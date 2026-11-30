<?php

namespace App\Services;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Tenant permissions are global (one catalogue); roles are created per
 * tenant (spatie "teams", team = tenant) from config('oms.role_templates'),
 * so each business can adjust its own roles without affecting others.
 */
class PermissionCatalog
{
    public const GUARD = 'web';

    public function syncPermissions(): void
    {
        foreach (config('oms.permissions') as $name) {
            Permission::findOrCreate($name, self::GUARD);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Create the default roles for the CURRENT tenant (call inside TenantContext::runAs). */
    public function createDefaultRoles(): void
    {
        $this->syncPermissions();

        foreach (config('oms.role_templates') as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, self::GUARD);
            $role->syncPermissions($permissions === '*' ? config('oms.permissions') : $permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
