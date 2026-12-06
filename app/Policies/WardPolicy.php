<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Ward;

class WardPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function view(User $user, Ward $ward): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isConsignmentOfficer();
    }

    public function update(User $user, Ward $ward): bool
    {
        return $user->isAdmin() || $user->isConsignmentOfficer();
    }

    public function delete(User $user, Ward $ward): bool
    {
        return $user->isAdmin();
    }
}
