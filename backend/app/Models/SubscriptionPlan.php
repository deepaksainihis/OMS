<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\RecordStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Configurable plan: prices, limits and features (never hard-coded).
 * Limits: null = unlimited.
 */
class SubscriptionPlan extends Model
{
    use SoftDeletes;

    /** Feature flags a plan can switch on/off. */
    public const FEATURES = [
        'inventory' => 'Inventory management',
        'invoice' => 'Invoice generation',
        'excel_export' => 'Excel export',
        'product_import' => 'Product import/export',
        'guest_mode' => 'Guest mode',
    ];

    protected $fillable = [
        'name', 'description', 'monthly_price', 'yearly_price', 'billing_cycle_options',
        'product_limit', 'employee_limit', 'features', 'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:3',
            'yearly_price' => 'decimal:3',
            'billing_cycle_options' => 'array',
            'features' => 'array',
            'product_limit' => 'integer',
            'employee_limit' => 'integer',
            'status' => RecordStatus::class,
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }

    public function priceFor(BillingCycle $cycle): ?string
    {
        return $cycle === BillingCycle::Monthly ? $this->monthly_price : $this->yearly_price;
    }

    public function offersCycle(BillingCycle $cycle): bool
    {
        return in_array($cycle->value, $this->billing_cycle_options ?? [], true);
    }

    public function hasFeature(string $feature): bool
    {
        return (bool) ($this->features[$feature] ?? false);
    }

    /** Snapshot stored on each subscription so later plan edits don't change existing contracts. */
    public function snapshot(): array
    {
        return [
            'plan_id' => $this->id,
            'name' => $this->name,
            'monthly_price' => $this->monthly_price,
            'yearly_price' => $this->yearly_price,
            'product_limit' => $this->product_limit,
            'employee_limit' => $this->employee_limit,
            'features' => $this->features,
        ];
    }
}
