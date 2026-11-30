<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Illuminate\Database\Eloquent\Model;

/** Common APK versions offered for download in every Business Portal. */
class AppRelease extends Model
{
    protected $fillable = [
        'version_name', 'version_code', 'file_path', 'file_size',
        'release_notes', 'is_mandatory', 'status', 'released_at',
    ];

    protected function casts(): array
    {
        return [
            'version_code' => 'integer',
            'file_size' => 'integer',
            'is_mandatory' => 'boolean',
            'status' => RecordStatus::class,
            'released_at' => 'datetime',
        ];
    }

    public static function latestActive(): ?self
    {
        return static::query()->where('status', RecordStatus::Active)->orderByDesc('version_code')->first();
    }
}
