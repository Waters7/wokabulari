<?php

namespace App\Actions\Attendance;

use App\Actions\Leave\SyncLeaveAttendance;
use App\Enums\AttendanceStatus;
use App\Enums\ReviewStatus;
use App\Models\LateAttendanceRequest;
use App\Models\User;
use App\Notifications\LateAttendanceReviewed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Tinjau pengajuan absen terlambat. Disetujui: absen harian tanggal itu tercatat Terlambat (lewat ApproveDailyAttendance,
 * sehingga poin terlambat berlaku) dengan swafoto & lokasi pengajuan sebagai bukti. Ditolak (alasan wajib): absen tidak diubah.
 */
class ReviewLateAttendance
{
    public function __construct(protected ApproveDailyAttendance $approve) {}

    public function handle(LateAttendanceRequest $request, User $reviewer, bool $approve, ?string $note = null): LateAttendanceRequest
    {
        if (! $request->isPending()) {
            throw new InvalidArgumentException(__('Pengajuan ini sudah ditinjau.'));
        }

        $note = trim((string) $note);
        if (! $approve && $note === '') {
            throw new InvalidArgumentException(__('Alasan penolakan wajib diisi.'));
        }

        DB::transaction(function () use ($request, $reviewer, $approve, $note) {
            if ($approve) {
                // Kolom catatan absen maks. 255 karakter; alasan lengkap tetap di pengajuan.
                $attendance = $this->approve->handle($reviewer, $request->user, $request->date, AttendanceStatus::Late,
                    Str::limit('Absen terlambat disetujui: '.$request->reason, SyncLeaveAttendance::NOTE_LIMIT));

                $sameDay = $request->created_at->toDateString() === $request->date->toDateString();
                $attendance->fill([
                    'checked_in_at' => $sameDay ? $request->created_at : $attendance->checked_in_at,
                    'selfie_path' => $request->selfie_path ?? $attendance->selfie_path,
                    'latitude' => $request->latitude ?? $attendance->latitude,
                    'longitude' => $request->longitude ?? $attendance->longitude,
                    'accuracy_m' => $request->accuracy_m ?? $attendance->accuracy_m,
                    'distance_m' => $request->distance_m ?? $attendance->distance_m,
                    'face_distance' => $request->face_distance ?? $attendance->face_distance,
                    'reject_reason' => null,
                ])->save();
            }

            $request->update([
                'status' => $approve ? ReviewStatus::Approved : ReviewStatus::Rejected,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note !== '' ? $note : null,
            ]);
        });

        $request->user->notify(new LateAttendanceReviewed($request->fresh()));

        return $request;
    }
}
