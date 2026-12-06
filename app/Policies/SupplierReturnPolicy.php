<?php

namespace App\Policies;

use App\Models\SupplierReturn;
use App\Models\User;

class SupplierReturnPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function view(User $user, SupplierReturn $supplierReturn): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isConsignmentOfficer();
    }

    public function update(User $user, SupplierReturn $supplierReturn): bool
    {
        return false;
    }

    public function delete(User $user, SupplierReturn $supplierReturn): bool
    {
        return false;
    }
}
