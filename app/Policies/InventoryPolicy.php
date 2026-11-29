<?php

namespace App\Policies;

use App\Models\User;

class InventoryPolicy
{
    public const RECEPTIONIST_ADJUSTMENT_LIMIT = 5;

    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function viewCosts(User $user): bool
    {
        return $user->isAdmin();
    }

    public function manage(User $user): bool
    {
        return $user->isReceptionist() || $user->isAdmin();
    }

    public function manageCatalog(User $user): bool
    {
        return $user->isAdmin();
    }

    public function approveAdjustment(User $user): bool
    {
        return $user->isAdmin();
    }
}
