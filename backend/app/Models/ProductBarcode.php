<?php

namespace App\Models;

use App\Enums\BarcodeType;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductBarcode extends Model
{
    use BelongsToTenant;

    protected $fillable = ['product_id', 'barcode', 'barcode_type'];

    protected function casts(): array
    {
        return ['barcode_type' => BarcodeType::class];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
