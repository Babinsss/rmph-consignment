<?php

namespace App\Policies;

use App\Models\StockRequest;
use App\Models\User;

class StockRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && (! $user->isWard() || $user->ward_id !== null);
    }

    public function view(User $user, StockRequest $stockRequest): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->isWard()) {
            return $stockRequest->ward_id === $user->ward_id;
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->is_active && (! $user->isWard() || $user->ward_id !== null);
    }

    public function update(User $user, StockRequest $stockRequest): bool
    {
        return false;
    }

    public function delete(User $user, StockRequest $stockRequest): bool
    {
        return false;
    }

    public function fulfill(User $user, StockRequest $stockRequest): bool
    {
        return $stockRequest->isPending()
            && ($user->isAdmin() || $user->isConsignmentOfficer() || $user->isPharmacist());
    }

    public function reject(User $user, StockRequest $stockRequest): bool
    {
        return $stockRequest->isPending()
            && ($user->isAdmin() || $user->isConsignmentOfficer() || $user->isPharmacist());
    }

    public function cancel(User $user, StockRequest $stockRequest): bool
    {
        if (! $stockRequest->isPending()) {
            return false;
        }

        return $user->isAdmin()
            || $user->isConsignmentOfficer()
            || ($user->isWard() && $stockRequest->ward_id === $user->ward_id);
    }
}
