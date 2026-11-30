<?php

namespace App\Models;

use App\Enums\DiscountType;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\TaxMode;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Orders are created only by OrderService. Monetary fields are computed on the
 * server by PricingService and never accepted from clients.
 */
class Order extends Model
{
    use BelongsToTenant;

    // No mass assignment: services write with forceFill().
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'customer_snapshot' => 'array',
            'tax_mode' => TaxMode::class,
            'prices_include_tax' => 'boolean',
            'is_inter_state' => 'boolean',
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:3',
            'subtotal' => 'decimal:3',
            'discount_amount' => 'decimal:3',
            'taxable_total' => 'decimal:3',
            'tax_amount' => 'decimal:3',
            'cgst_total' => 'decimal:3',
            'sgst_total' => 'decimal:3',
            'igst_total' => 'decimal:3',
            'round_off' => 'decimal:3',
            'total_amount' => 'decimal:3',
            'paid_total' => 'decimal:3',
            'refunded_total' => 'decimal:3',
            'returned_total' => 'decimal:3',
            'payment_status' => OrderPaymentStatus::class,
            'order_status' => OrderStatus::class,
            'cancelled_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PaymentRecord::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SalesReturn::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
