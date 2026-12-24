<?php

namespace App\Policies;

use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\User;

class AssessmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('assessment.manage') || $user->can('session.view-all');
    }

    public function view(User $user, Assessment $assessment): bool
    {
        if ($assessment->user_id === $user->id) {
            return $assessment->isPublished();
        }

        return $user->can('session.view-all')
            || ($assessment->classroom !== null && $this->viewClass($user, $assessment->classroom));
    }

    /** Pengajar kelas (dengan permission assessment.manage) membuka penilaian kelasnya, termasuk arsip. */
    public function viewClass(User $user, Classroom $classroom): bool
    {
        return $user->can('assessment.manage') && $classroom->hasTeacher($user);
    }

    /** Mengisi dan menerbitkan penilaian; tidak untuk angkatan yang diarsipkan. */
    public function manage(User $user, Classroom $classroom): bool
    {
        return ! $classroom->isArchived() && $this->viewClass($user, $classroom);
    }
}
