<?php

namespace App\Filament\Business\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Resource authorisation by tenant-scoped permission (spatie, team = tenant),
 * not by role name. Each resource declares:
 *
 *   protected static array $permissions = ['viewAny' => 'products.view', 'create' => 'products.create', ...];
 *
 * Abilities without a mapped permission are denied. Record access is
 * additionally limited to the current tenant by the global TenantScope.
 */
trait AuthorizesWithPermissions
{
    protected static function allowed(string $ability): bool
    {
        $permission = static::$permissions[$ability] ?? null;
        $user = auth()->user();

        return $permission !== null && $user instanceof User && $user->can($permission);
    }

    public static function canViewAny(): bool
    {
        return static::allowed('viewAny');
    }

    public static function canView(Model $record): bool
    {
        return static::allowed('viewAny');
    }

    public static function canCreate(): bool
    {
        return static::allowed('create');
    }

    public static function canEdit(Model $record): bool
    {
        return static::allowed('update');
    }

    public static function canDelete(Model $record): bool
    {
        return static::allowed('delete');
    }

    public static function canDeleteAny(): bool
    {
        return false; // no bulk deletes in the business portal
    }
}
