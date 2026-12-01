<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\PlatformUser;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/** Writes audit entries for platform (Super Admin) and tenant actions. */
class ActivityLogger
{
    public function log(string $action, ?Model $entity = null, array $details = [], ?int $tenantId = null, PlatformUser|User|null $actor = null): void
    {
        $actor ??= auth()->user();

        TenantContext::bypass(fn () => (new ActivityLog)->forceFill([
            'tenant_id' => $tenantId ?? TenantContext::id() ?? ($entity?->getAttribute('tenant_id')),
            'user_id' => $actor instanceof User ? $actor->id : null,
            'platform_user_id' => $actor instanceof PlatformUser ? $actor->id : null,
            'action' => $action,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
            'details' => $details ?: null,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
        ])->save());
    }
}
