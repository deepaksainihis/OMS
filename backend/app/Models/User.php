<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Tenancy\BelongsToTenant;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Tenant user: business owner, manager, employee or the guest account.
 * Identifiers (username/email/mobile) are unique per tenant only.
 */
class User extends Authenticatable implements FilamentUser, HasName
{
    use BelongsToTenant, HasApiTokens, HasRoles, Notifiable, SoftDeletes;

    protected string $guard_name = 'web';

    protected $fillable = ['name', 'username', 'email', 'mobile', 'password', 'status'];

    protected $hidden = ['password', 'pin', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'pin' => 'hashed',
            'is_owner' => 'boolean',
            'is_guest' => 'boolean',
            'status' => RecordStatus::class,
            'last_login_at' => 'datetime',
        ];
    }

    /** Business Portal access: active, non-guest users. Tenant/subscription checks run in middleware. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'business'
            && $this->status === RecordStatus::Active
            && ! $this->is_guest;
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    public function isActive(): bool
    {
        return $this->status === RecordStatus::Active;
    }
}
