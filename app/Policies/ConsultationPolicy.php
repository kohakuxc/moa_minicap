<?php

namespace App\Policies;

use App\Models\Consultation;
use App\Models\User;

class ConsultationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOptometrist();
    }

    public function view(User $user, Consultation $consultation): bool
    {
        return $user->isOptometrist();
    }

    public function create(User $user): bool
    {
        return $user->isOptometrist();
    }

    public function update(User $user, Consultation $consultation): bool
    {
        if ($consultation->status === Consultation::STATUS_COMPLETED) {
            return false;
        }

        return $user->isOptometrist();
    }

    public function completeClinical(User $user): bool
    {
        return $user->isOptometrist();
    }
}
