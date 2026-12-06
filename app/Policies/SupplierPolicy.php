<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isConsignmentOfficer();
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $user->isAdmin() || $user->isConsignmentOfficer();
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        return $user->isAdmin();
    }
}
