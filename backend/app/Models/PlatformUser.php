<?php

namespace App\Models;

use App\Enums\PlatformRole;
use App\Enums\RecordStatus;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Super Admin portal user (guard: platform). Never a tenant user.
 */
class PlatformUser extends Authenticatable implements FilamentUser, HasName
{
    use Notifiable, SoftDeletes;

    protected $fillable = ['name', 'email', 'password', 'role', 'status'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => PlatformRole::class,
            'status' => RecordStatus::class,
            'last_login_at' => 'datetime',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin' && $this->status === RecordStatus::Active;
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === PlatformRole::SuperAdmin;
    }

    /** Only super admins may approve subscription payments (spec §4A). */
    public function canApprovePayments(): bool
    {
        return $this->isSuperAdmin() && $this->status === RecordStatus::Active;
    }
}
