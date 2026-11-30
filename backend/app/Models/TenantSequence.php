<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Counter row for per-tenant, per-year document numbers. Use NumberSequenceService. */
class TenantSequence extends Model
{
    use BelongsToTenant;

    protected $fillable = ['sequence_key', 'year', 'next_value'];
}
