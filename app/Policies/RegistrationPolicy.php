<?php

namespace App\Policies;

use App\Models\Registration;
use App\Models\User;

/**
 * Pendaftar kelas magang: dikelola admin program, dibaca pimpinan. Pengajar tidak melihat data pendaftar.
 */
class RegistrationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('participant.manage') || $user->can('dashboard.leader');
    }

    public function view(User $user, Registration $registration): bool
    {
        return $this->viewAny($user);
    }

    /** Terima, tolak, dan buat akun peserta. */
    public function update(User $user, Registration $registration): bool
    {
        return $user->can('participant.manage');
    }

    public function delete(User $user, Registration $registration): bool
    {
        return $user->can('participant.manage') && ! $registration->isEnrolled();
    }
}
