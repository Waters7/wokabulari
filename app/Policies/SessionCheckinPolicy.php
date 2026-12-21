<?php

namespace App\Policies;

use App\Models\LearningSession;
use App\Models\SessionCheckin;
use App\Models\User;

class SessionCheckinPolicy
{
    /** Daftar hadir QR: pengelola sesi dan pimpinan (baca saja). */
    public function viewAny(User $user, LearningSession $session): bool
    {
        return $user->can('session.view-all') || $user->can('update', $session);
    }

    public function view(User $user, SessionCheckin $checkin): bool
    {
        return $this->viewAny($user, $checkin->session);
    }

    /** Buka, ubah jam, atau tutup absen QR: hanya pengelola sesi. */
    public function manage(User $user, LearningSession $session): bool
    {
        return $user->can('update', $session);
    }
}
