<?php

namespace App\Models;

use App\Enums\SubscriptionPaymentMethod;
use App\Enums\SubscriptionPaymentStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Manually recorded subscription payment; approved only by a Super Admin. */
class SubscriptionPayment extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'subscription_id', 'amount', 'currency_code', 'payment_method',
        'payment_reference', 'payment_date', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:3',
            'payment_method' => SubscriptionPaymentMethod::class,
            'status' => SubscriptionPaymentStatus::class,
            'payment_date' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'recorded_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'approved_by');
    }
}
