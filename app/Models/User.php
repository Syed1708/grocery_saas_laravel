<?php

namespace App\Models;

use App\Traits\BelongsToBranch; // 👈 1. Import Trait
use HasinHayder\Tyro\Concerns\HasTyroRoles;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    // 👇 2. Add BelongsToBranch here
    use BelongsToBranch, HasApiTokens, HasFactory, HasTyroRoles, Notifiable;

    protected $fillable = [
        'branch_id',
        'name',
        'email',
        'phone',
        'password',
        'supervisor_pin',
        'custom_permissions',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'supervisor_pin',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'supervisor_pin' => 'hashed',
            'custom_permissions' => 'array',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super-admin');
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('admin') || $this->hasRole('super-admin') || $this->hasRole('owner');
    }

    public function isVendor(): bool
    {
        return $this->hasRole('vendor');
    }

    public function isManager(): bool
    {
        return $this->hasRole('manager');
    }

    public function isCashier(): bool
    {
        return $this->hasRole('cashier');
    }

    public function allPrivileges()
    {
        return $this->roles->flatMap(function ($role) {
            return $role->privileges ?? collect();
        })->unique('id');
    }

    /**
     * Link user account to their staff profile
     */
    public function staffProfile(): HasOne
    {
        return $this->hasOne(StaffProfile::class, 'user_id');
    }
}
