<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only audit trail of every subscription action. */
class SubscriptionHistory extends Model
{
    use BelongsToTenant;

    protected $table = 'subscription_history';

    public const UPDATED_AT = null;

    protected $fillable = ['subscription_id', 'action', 'old_values', 'new_values', 'performed_by', 'notes'];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Subscription history is append-only.'));
        static::deleting(fn () => throw new LogicException('Subscription history is append-only.'));
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'performed_by');
    }
}
