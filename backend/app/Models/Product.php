<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * `stock` is a cached balance maintained ONLY by InventoryService.
 * The inventory_transactions ledger is the source of truth.
 */
class Product extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'category_id', 'tax_rate_id', 'sku', 'name', 'description', 'unit', 'hsn_code',
        'cost_price', 'selling_price', 'minimum_stock', 'image', 'status',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:3',
            'selling_price' => 'decimal:3',
            'stock' => 'decimal:3',
            'minimum_stock' => 'decimal:3',
            'status' => RecordStatus::class,
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id')->withTrashed();
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    public function inventoryTransactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    public function scopeLowStock(Builder $query): Builder
    {
        return $query->whereColumn('stock', '<=', 'minimum_stock');
    }

    public function allowsDecimalQuantity(): bool
    {
        return (bool) config("oms.units.{$this->unit}.allows_decimal", false);
    }
}
