<?php

namespace App\Models;

use App\Enums\DiscountType;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Price/name snapshot of a sold product. Never re-priced after placement. */
class OrderItem extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:3',
            'quantity' => 'decimal:3',
            'line_gross' => 'decimal:3',
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:3',
            'discount_amount' => 'decimal:3',
            'line_net' => 'decimal:3',
            'order_discount_share' => 'decimal:3',
            'tax_rate' => 'decimal:3',
            'taxable_amount' => 'decimal:3',
            'tax_amount' => 'decimal:3',
            'cgst_amount' => 'decimal:3',
            'sgst_amount' => 'decimal:3',
            'igst_amount' => 'decimal:3',
            'line_total' => 'decimal:3',
            'returned_quantity' => 'decimal:3',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
