<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductCategory extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = ['name', 'description', 'status'];

    protected function casts(): array
    {
        return ['status' => RecordStatus::class];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }
}
