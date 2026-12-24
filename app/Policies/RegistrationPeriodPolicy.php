<?php

namespace App\Policies;

use App\Models\RegistrationPeriod;
use App\Models\User;

class RegistrationPeriodPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('participant.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('participant.manage');
    }

    public function update(User $user, RegistrationPeriod $period): bool
    {
        return $user->can('participant.manage');
    }

    public function delete(User $user, RegistrationPeriod $period): bool
    {
        return $user->can('participant.manage');
    }
}
