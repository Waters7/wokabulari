<?php

namespace App\Policies;

use App\Enums\SessionStatus;
use App\Models\LearningSession;
use App\Models\User;

class LearningSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('session.manage') || $user->can('session.view-all');
    }

    public function view(User $user, LearningSession $session): bool
    {
        if ($user->can('session.view-all') || $this->teaches($user, $session)) {
            return true;
        }

        return $user->isParticipant() && $session->classroom->participants()->whereKey($user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('session.manage');
    }

    /** Kelola sesi: pengajar kelas atau admin program. Sesi angkatan yang diarsipkan hanya bisa dibaca. */
    public function update(User $user, LearningSession $session): bool
    {
        return $user->can('session.manage') && ! $session->classroom?->isArchived() && ($this->teaches($user, $session) || $user->can('classroom.manage'));
    }

    /** Hanya sesi yang sudah dibatalkan yang bisa dihapus (sesi terjadwal dibatalkan dulu). */
    public function delete(User $user, LearningSession $session): bool
    {
        return $this->update($user, $session) && $session->status === SessionStatus::Cancelled;
    }

    /** Input komponen, skor, dan catatan sesi. */
    public function assess(User $user, LearningSession $session): bool
    {
        return $user->can('assessment.manage') && ! $session->classroom?->isArchived() && $this->teaches($user, $session);
    }

    /** Pengajar sesi, pengajar pendamping sesi, atau pengajar utama kelas (melihat semua sesi kelasnya). Pengajar tim lain hanya sesinya. */
    protected function teaches(User $user, LearningSession $session): bool
    {
        return $session->classroom?->teacher_id === $user->id || $session->isTaughtBy($user);
    }
}
