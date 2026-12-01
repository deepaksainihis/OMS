<?php

namespace App\Filament\Business\Resources\Roles\Pages;

use App\Filament\Business\Resources\Roles\RoleResource;
use App\Tenancy\TenantContext;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Spatie\Permission\Models\Role;

class ManageRoles extends ManageRecords
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New role')
                ->using(function (array $data): Role {
                    // Created explicitly for THIS business (never a global role).
                    $role = Role::query()->create([
                        'name' => $data['name'],
                        'guard_name' => 'web',
                        'tenant_id' => TenantContext::id(),
                    ]);
                    RoleResource::syncPermissions($role, $data);

                    return $role;
                }),
        ];
    }
}
