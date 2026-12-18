<?php

namespace App\Actions\Attendance;

use App\Enums\AttendanceStatus;
use App\Events\DailyAttendanceRecorded;
use App\Models\DailyAttendance;
use App\Models\User;
use App\Services\AttendanceVerifier;
use App\Services\FaceMatcher;
use App\Services\ImageService;
use App\Support\AttendanceSchedule;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Absen harian peserta: verifikasi wajah + geofence di server (SPEC 3.2).
 *
 * Hasil gagal verifikasi tetap disimpan sebagai "ditolak" beserta alasannya; peserta boleh mencoba lagi.
 */
class RecordDailyAttendance
{
    public function __construct(
        protected FaceMatcher $faces,
        protected ImageService $images,
        protected AttendanceVerifier $verifier,
    ) {}

    /**
     * @param  array{descriptor?: list<float>|null, selfie?: string|null, latitude?: float|null, longitude?: float|null, accuracy?: float|null, device?: string|null}  $payload
     */
    public function handle(User $user, array $payload, ?CarbonInterface $now = null): DailyAttendance
    {
        $now ??= now();

        if (! $user->isParticipant()) {
            throw new InvalidArgumentException(__('Absen harian hanya untuk peserta.'));
        }

        $existing = DailyAttendance::query()->where('user_id', $user->id)->whereDate('date', $now->toDateString())->first();

        if ($existing && $existing->status !== AttendanceStatus::Rejected) {
            throw new InvalidArgumentException(__('Kamu sudah absen hari ini (:existing).', ['existing' => $existing->status->label()]));
        }

        $classroom = $user->activeClassroom();
        if (! $classroom) {
            throw new InvalidArgumentException(__('Kamu belum terdaftar di kelas aktif. Hubungi admin program.'));
        }

        // Jadwal absen diatur per angkatan (hari & jam); divalidasi di server.
        $schedule = AttendanceSchedule::forBatch($classroom->batch);

        if (! $schedule->isScheduledDay($now)) {
            throw new InvalidArgumentException(__('Hari ini tidak ada absen harian (:days_label).', ['days_label' => $schedule->daysLabel()]));
        }

        if ($now->lt($schedule->opensOn($now))) {
            throw new InvalidArgumentException(__('Absen harian dibuka mulai pukul :opens_at WITA.', ['opens_at' => jam($schedule->opensAt)]));
        }

        if (($closes = $schedule->closesOn($now)) && $now->gt($closes)) {
            throw new InvalidArgumentException(__('Absen harian sudah ditutup pukul :closes_at WITA. Hubungi pengajar bila ada kendala.', ['closes_at' => jam($schedule->closesAt)]));
        }

        $profile = $user->profile;
        $faceEnabled = $this->faces->enabled();

        if ($faceEnabled && ! $profile?->hasFaceReference()) {
            throw new InvalidArgumentException(__('Daftarkan wajah referensi dulu di menu Profil → Wajah referensi.'));
        }

        // Lokasi lalu wajah; masalah pertama menjadi alasan penolakan.
        $check = $this->verifier->check($user, $classroom, $payload);
        $rejection = $check['problems'][0] ?? null;
        ['latitude' => $latitude, 'longitude' => $longitude, 'accuracy' => $accuracy, 'distance' => $distance, 'face_distance' => $faceDistance] = $check;

        $selfiePath = null;
        if (! empty($payload['selfie'])) {
            $selfiePath = $this->images->storeDataUri($payload['selfie'], 'selfies/'.$now->format('Y/m'), 480, 70);
        }

        $status = $rejection ? AttendanceStatus::Rejected : ($now->gt($schedule->lateAfterOn($now)) ? AttendanceStatus::Late : AttendanceStatus::Present);

        $attendance = DB::transaction(function () use ($user, $now, $existing, $selfiePath, $faceDistance, $latitude, $longitude, $accuracy, $distance, $status, $rejection, $payload) {
            $attendance = $existing ?? new DailyAttendance(['user_id' => $user->id, 'date' => $now->toDateString(), 'attempts' => 0]);

            $attendance->fill([
                'checked_in_at' => $now,
                'selfie_path' => $selfiePath ?? $attendance->selfie_path,
                'face_distance' => $faceDistance,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'accuracy_m' => $accuracy,
                'distance_m' => $distance,
                'status' => $status,
                'reject_reason' => $rejection,
                'device_info' => isset($payload['device']) ? mb_substr((string) $payload['device'], 0, 250) : null,
            ]);
            $attendance->attempts = ($attendance->attempts ?? 0) + 1;
            $attendance->save();

            return $attendance;
        });

        if ($attendance->isAttended()) {
            event(new DailyAttendanceRecorded($attendance));
        }

        return $attendance;
    }
}
