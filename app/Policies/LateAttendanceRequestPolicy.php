<?php

namespace App\Policies;

use App\Models\DailyAttendance;
use App\Models\LateAttendanceRequest;
use App\Models\User;

class LateAttendanceRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('attendance.approve') || $user->can('attendance.view-all');
    }

    /** Peserta sendiri, atau petugas yang boleh meninjau (bukan wali). */
    public function view(User $user, LateAttendanceRequest $request): bool
    {
        return $request->user_id === $user->id || $this->review($user, $request);
    }

    public function create(User $user): bool
    {
        return $user->isParticipant();
    }

    /** Ditinjau oleh yang boleh menandai absen harian peserta itu: pengajar kelasnya atau admin program. */
    public function review(User $user, LateAttendanceRequest $request): bool
    {
        return $request->user !== null && $user->can('approve', [DailyAttendance::class, $request->user]);
    }
}
