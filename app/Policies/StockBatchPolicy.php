<?php

namespace App\Policies;

use App\Models\StockBatch;
use App\Models\User;

class StockBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function view(User $user, StockBatch $stockBatch): bool
    {
        return $user->is_active && ! $user->isWard();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, StockBatch $stockBatch): bool
    {
        return $user->isAdmin() || $user->isConsignmentOfficer();
    }

    public function delete(User $user, StockBatch $stockBatch): bool
    {
        return false;
    }
}
