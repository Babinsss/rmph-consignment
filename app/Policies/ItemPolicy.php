<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\User;

class ItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function view(User $user, Item $item): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isConsignmentOfficer();
    }

    public function update(User $user, Item $item): bool
    {
        return $user->isAdmin() || $user->isConsignmentOfficer();
    }

    public function delete(User $user, Item $item): bool
    {
        return $user->isAdmin();
    }
}
