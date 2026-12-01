<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Per-business key/value settings (tax inclusive, discount limits, guest mode ...). */
class TenantSetting extends Model
{
    use BelongsToTenant;

    protected $fillable = ['setting_key', 'setting_value'];

    /** Read a setting for the current tenant, falling back to config defaults. */
    public static function get(string $key, ?string $default = null): ?string
    {
        $value = static::query()->where('setting_key', $key)->value('setting_value');

        return $value ?? config("oms.tenant_defaults.{$key}") ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['setting_key' => $key], ['setting_value' => $value]);
    }

    public static function bool(string $key): bool
    {
        return (bool) (int) (static::get($key) ?? '0');
    }
}
