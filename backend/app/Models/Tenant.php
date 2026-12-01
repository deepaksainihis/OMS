<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Enums\TaxMode;
use App\Enums\TenantStatus;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A registered business. Platform-level record (not tenant-scoped itself).
 * Manual suspension (status) is kept separate from subscription expiry.
 */
class Tenant extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'business_name', 'business_code', 'owner_name', 'email', 'mobile',
        'address', 'city', 'state', 'country',
        'currency_code', 'tax_mode', 'tax_id', 'timezone', 'grace_days',
    ];

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'tax_mode' => TaxMode::class,
            'suspended_at' => 'datetime',
            'setup_completed_at' => 'datetime',
            'is_demo' => 'boolean',
            'grace_days' => 'integer',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class)->withoutGlobalScope(TenantScope::class);
    }

    /** The subscription currently granting (or last granted) access. */
    public function currentSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Grace, SubscriptionStatus::Suspended])
            ->latestOfMany('end_date');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class)->withoutGlobalScope(TenantScope::class);
    }

    public function subscriptionHistory(): HasMany
    {
        return $this->hasMany(SubscriptionHistory::class)->withoutGlobalScope(TenantScope::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class)->withoutGlobalScope(TenantScope::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class)->withoutGlobalScope(TenantScope::class);
    }

    public function owner(): HasOne
    {
        return $this->hasOne(User::class)->withoutGlobalScope(TenantScope::class)->where('is_owner', true);
    }

    public function settings(): HasMany
    {
        return $this->hasMany(TenantSetting::class)->withoutGlobalScope(TenantScope::class);
    }

    public function effectiveGraceDays(): int
    {
        return $this->grace_days ?? (int) PlatformSetting::get('default_grace_days', '0');
    }

    public function isSuspended(): bool
    {
        return $this->status === TenantStatus::Suspended;
    }

    /** Currency is locked once the business has its first order. */
    public function isCurrencyLocked(): bool
    {
        return Order::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $this->id)->exists();
    }

    public function currencyDecimals(): int
    {
        return (int) config("oms.currencies.{$this->currency_code}.decimals", 2);
    }
}
