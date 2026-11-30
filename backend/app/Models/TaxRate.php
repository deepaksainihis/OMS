<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaxRate extends Model
{
    use BelongsToTenant;

    protected $fillable = ['name', 'rate', 'status'];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:3',
            'status' => RecordStatus::class,
        ];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
