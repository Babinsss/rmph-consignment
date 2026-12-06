<?php

namespace App\Policies;

use App\Models\Delivery;
use App\Models\User;

class DeliveryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function view(User $user, Delivery $delivery): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isConsignmentOfficer();
    }

    public function update(User $user, Delivery $delivery): bool
    {
        return false;
    }

    public function delete(User $user, Delivery $delivery): bool
    {
        return false;
    }
}
