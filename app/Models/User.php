<?php

namespace App\Models;

use App\Enums\UserRole;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'ward_id',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isWard()) {
            return $this->ward_id !== null && (bool) $this->ward?->is_active;
        }

        return true;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isConsignmentOfficer(): bool
    {
        return $this->role === UserRole::ConsignmentOfficer;
    }

    public function isPharmacist(): bool
    {
        return $this->role === UserRole::Pharmacist;
    }

    public function isWard(): bool
    {
        return $this->role === UserRole::Ward;
    }

    public function isCsr(): bool
    {
        return $this->is_active
            && $this->isWard()
            && $this->ward !== null
            && $this->ward->is_active
            && strtoupper(trim((string) $this->ward->code)) === 'CSR';
    }

    public function canAccessCsrSalesReport(): bool
    {
        return $this->is_active && ($this->isAdmin() || $this->isCsr());
    }

    public function canAccessCsrStockCard(): bool
    {
        return $this->is_active && ($this->isAdmin() || $this->isConsignmentOfficer() || $this->isCsr());
    }
}
