<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = ['name', 'mobile', 'email', 'address', 'state', 'tax_id', 'notes', 'status'];

    protected function casts(): array
    {
        return [
            'is_walk_in' => 'boolean',
            'status' => RecordStatus::class,
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** Snapshot stored on orders/invoices so later edits never change history. */
    public function snapshot(): array
    {
        return $this->only(['id', 'name', 'mobile', 'email', 'address', 'state', 'tax_id']);
    }
}
