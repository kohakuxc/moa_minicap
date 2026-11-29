<?php

namespace App\Policies;

use App\Models\Consultation;
use App\Models\User;

class ConsultationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Consultation $consultation): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->isStaff();
    }

    public function update(User $user, Consultation $consultation): bool
    {
        return $user->isStaff();
    }

    public function completeClinical(User $user): bool
    {
        return $user->isOptometrist();
    }
}
