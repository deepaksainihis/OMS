<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Audit log. tenant_id is null for platform-level actions. */
class ActivityLog extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public function allowsNullTenant(): bool
    {
        return true;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function platformUser(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class)->withTrashed();
    }
}
