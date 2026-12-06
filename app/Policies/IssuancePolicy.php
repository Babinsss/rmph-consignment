<?php

namespace App\Policies;

use App\Models\Issuance;
use App\Models\User;

class IssuancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function view(User $user, Issuance $issuance): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isConsignmentOfficer() || $user->isPharmacist();
    }

    public function update(User $user, Issuance $issuance): bool
    {
        return false;
    }

    public function delete(User $user, Issuance $issuance): bool
    {
        return false;
    }
}
