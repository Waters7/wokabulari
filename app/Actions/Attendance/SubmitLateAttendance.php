<?php

namespace App\Actions\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\ReviewStatus;
use App\Enums\Role;
use App\Models\Classroom;
use App\Models\DailyAttendance;
use App\Models\LateAttendanceRequest;
use App\Models\User;
use App\Notifications\LateAttendanceRequested;
use App\Services\AttendanceVerifier;
use App\Services\FaceMatcher;
use App\Services\ImageService;
use App\Support\AttendanceSchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Pengajuan absen terlambat oleh peserta: hari ini setelah absen harian ditutup, atau hari absen s.d. 2 hari sebelumnya.
 * Swafoto + lokasi + alasan wajib; wajah/lokasi yang tidak cocok tetap boleh diajukan dan dicatat sebagai peringatan.
 * Status menunggu persetujuan pengajar kelas atau admin program (ReviewLateAttendance).
 */
class SubmitLateAttendance
{
    /** Status absen harian yang membuat pengajuan tidak perlu lagi. */
    private const RECORDED = [AttendanceStatus::Present, AttendanceStatus::Late, AttendanceStatus::Excused, AttendanceStatus::Sick];

    public function __construct(
        protected AttendanceVerifier $verifier,
        protected FaceMatcher $faces,
        protected ImageService $images,
    ) {}

    /**
     * Tanggal yang masih bisa diajukan peserta, terbaru dulu.
     *
     * @return list<CarbonImmutable>
     */
    public function eligibleDates(User $user, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::parse($now ?? now());
        $classroom = $user->activeClassroom();
        if (! $user->isParticipant() || ! $classroom) {
            return [];
        }

        $schedule = AttendanceSchedule::forBatch($classroom->batch);
        $from = $now->startOfDay()->subDays(LateAttendanceRequest::MAX_DAYS_BACK);
        $range = [$from->toDateString(), $now->toDateString()];
        $taken = DailyAttendance::query()->where('user_id', $user->id)->whereBetween('date', $range)->whereIn('status', self::RECORDED)->get()
            ->concat(LateAttendanceRequest::query()->where('user_id', $user->id)->whereBetween('date', $range)->get())
            ->map(fn ($row) => $row->date->toDateString())->all();

        $dates = [];
        for ($day = $now->startOfDay(); $day->gte($from); $day = $day->subDay()) {
            if (! in_array($day->toDateString(), $taken, true) && $this->notAllowed($schedule, $classroom, $day, $now) === null) {
                $dates[] = $day;
            }
        }

        return $dates;
    }

    /**
     * @param  array<string, mixed>  $payload  descriptor, selfie, latitude, longitude, accuracy (seperti absen harian)
     */
    public function handle(User $user, string $date, string $reason, array $payload, ?CarbonInterface $now = null): LateAttendanceRequest
    {
        $now = CarbonImmutable::parse($now ?? now());

        if (! $user->isParticipant()) {
            throw new InvalidArgumentException(__('Pengajuan absen terlambat hanya untuk peserta.'));
        }

        $classroom = $user->activeClassroom();
        if (! $classroom) {
            throw new InvalidArgumentException(__('Kamu belum terdaftar di kelas aktif. Hubungi admin program.'));
        }

        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new InvalidArgumentException(__('Tuliskan alasan terlambat (minimal 5 karakter).'));
        }
        if (mb_strlen($reason) > 1000) {
            throw new InvalidArgumentException('Alasan terlalu panjang (maksimal 1000 karakter).');
        }

        $day = CarbonImmutable::parse($date)->startOfDay();
        $schedule = AttendanceSchedule::forBatch($classroom->batch);
        if ($problem = $this->notAllowed($schedule, $classroom, $day, $now)) {
            throw new InvalidArgumentException($problem);
        }

        $existing = DailyAttendance::query()->where('user_id', $user->id)->whereDate('date', $day->toDateString())->first();
        if ($existing && in_array($existing->status, self::RECORDED, true)) {
            throw new InvalidArgumentException(__('Absen tanggal itu sudah tercatat :existing.', ['existing' => $existing->status->label()]));
        }

        if (LateAttendanceRequest::query()->where('user_id', $user->id)->whereDate('date', $day->toDateString())->exists()) {
            throw new InvalidArgumentException(__('Pengajuan absen terlambat untuk tanggal itu sudah dikirim.'));
        }

        if ($this->faces->enabled() && ! $user->profile?->hasFaceReference()) {
            throw new InvalidArgumentException(__('Daftarkan wajah referensi dulu di menu Profil → Wajah referensi.'));
        }

        if (empty($payload['selfie'])) {
            throw new InvalidArgumentException(__('Swafoto wajib untuk pengajuan absen terlambat. Ulangi pengambilan wajah.'));
        }

        $check = $this->verifier->check($user, $classroom, $payload);
        $selfie = $this->images->storeDataUri($payload['selfie'], 'selfies/'.$now->format('Y/m'), 480, 70);

        $request = LateAttendanceRequest::query()->create([
            'user_id' => $user->id,
            'date' => $day->toDateString(),
            'reason' => $reason,
            'selfie_path' => $selfie,
            'latitude' => $check['latitude'],
            'longitude' => $check['longitude'],
            'accuracy_m' => $check['accuracy'],
            'distance_m' => $check['distance'],
            'face_distance' => $check['face_distance'],
            'warnings' => $check['problems'],
            'status' => ReviewStatus::Pending,
        ]);

        activity('kehadiran')->causedBy($user)->performedOn($request)
            ->withProperties(['tanggal' => $day->toDateString(), 'peringatan' => $check['problems']])
            ->log('Mengajukan absen terlambat');

        // Pengajar kelas peserta (utama & tim) + admin program.
        $classroomIds = $user->classrooms()->pluck('classrooms.id');
        $mainTeachers = Classroom::query()->whereKey($classroomIds)->pluck('teacher_id')->filter();
        $reviewers = User::query()->active()->whereKeyNot($user->id)
            ->where(fn ($q) => $q->whereHas('teachingClassrooms', fn ($c) => $c->whereIn('classrooms.id', $classroomIds))
                ->orWhereIn('id', $mainTeachers)
                ->orWhereHas('roles', fn ($r) => $r->where('name', Role::ProgramAdmin->value)))
            ->get();
        Notification::send($reviewers, new LateAttendanceRequested($request));

        return $request;
    }

    /** Alasan tanggal tidak bisa diajukan, atau null bila boleh. */
    protected function notAllowed(AttendanceSchedule $schedule, Classroom $classroom, CarbonImmutable $day, CarbonImmutable $now): ?string
    {
        $today = $now->startOfDay();

        if ($day->gt($today)) {
            return __('Tanggal itu belum lewat.');
        }

        if ($day->lt($today->subDays(LateAttendanceRequest::MAX_DAYS_BACK))) {
            return __('Absen terlambat hanya bisa diajukan s.d. :value hari setelah tanggal absen.', ['value' => LateAttendanceRequest::MAX_DAYS_BACK]);
        }

        if (! $schedule->isScheduledDay($day)) {
            return __('Tanggal itu bukan hari absen harian (:days_label).', ['days_label' => $schedule->daysLabel()]);
        }

        $start = $classroom->batch?->start_date;
        if ($start && $day->lt(CarbonImmutable::parse($start)->startOfDay())) {
            return __('Tanggal itu sebelum program dimulai.');
        }

        if ($day->eq($today)) {
            $closes = $schedule->closesOn($now);
            if (! $closes || $now->lte($closes)) {
                return __('Absen harian hari ini masih dibuka. Pakai tombol absen biasa.');
            }
        }

        return null;
    }
}
