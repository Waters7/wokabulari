<?php

namespace App\Actions\Sessions;

use App\Enums\AttendanceStatus;
use App\Enums\CheckinAttendeeType;
use App\Events\SessionAttendanceRecorded;
use App\Models\LearningSession;
use App\Models\SessionAttendance;
use App\Models\SessionCheckin;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

/**
 * Absen QR tanpa login. Peserta, pengajar, dan staf dikenali dari No. HP akun; nomor lain dicatat sebagai tamu.
 * Peserta kelas sesi itu juga tercatat hadir di sesi. Jam buka/tutup selalu diperiksa di server.
 */
class RecordPublicCheckin
{
    /** Banyak HP bisa berbagi satu IP (Wi-Fi tempat acara, NAT operator seluler), jadi batasnya longgar. */
    public const MAX_PER_MINUTE = 120;

    /**
     * Cari pemilik nomor. Mengembalikan kehadiran yang sudah ada bila nomor itu sudah absen.
     *
     * @return array{phone: string, user: User|null, existing: SessionCheckin|null}
     */
    public function lookup(LearningSession $session, string $phone, ?string $ip = null): array
    {
        $this->ensureOpen($session);
        $this->throttle($ip);

        $normalized = Phone::normalize($phone);

        if (! $normalized || ! preg_match('/^62\d{8,13}$/', $normalized)) {
            throw new InvalidArgumentException(__('Nomor HP tidak valid. Contoh: 081234567890.'));
        }

        return [
            'phone' => $normalized,
            'user' => User::query()->active()->where('phone', $normalized)->first(),
            'existing' => $session->checkins()->where('phone', $normalized)->first(),
        ];
    }

    /**
     * @param  array{phone: string, name?: string|null, institution?: string|null}  $data
     * @return array{checkin: SessionCheckin, created: bool}
     */
    public function handle(LearningSession $session, array $data, ?string $ip = null, ?string $userAgent = null): array
    {
        ['phone' => $phone, 'user' => $user, 'existing' => $existing] = $this->lookup($session, $data['phone'], $ip);

        if ($existing) {
            return ['checkin' => $existing, 'created' => false];
        }

        if (! $user && (blank($data['name'] ?? null) || blank($data['institution'] ?? null))) {
            throw new InvalidArgumentException(__('Isi nama dan instansi untuk absen sebagai tamu.'));
        }

        try {
            $checkin = $this->store($session, $user, $phone, $data, $ip, $userAgent);
        } catch (UniqueConstraintViolationException) {
            // Dua kali tekan bersamaan: pakai catatan yang sudah tersimpan.
            return ['checkin' => $session->checkins()->where('phone', $phone)->firstOrFail(), 'created' => false];
        }

        return ['checkin' => $checkin, 'created' => true];
    }

    /**
     * @param  array{phone: string, name?: string|null, institution?: string|null}  $data
     */
    protected function store(LearningSession $session, ?User $user, string $phone, array $data, ?string $ip, ?string $userAgent): SessionCheckin
    {
        return DB::transaction(function () use ($session, $user, $phone, $data, $ip, $userAgent) {
            $checkin = $session->checkins()->create([
                'user_id' => $user?->id,
                'attendee_type' => $user ? CheckinAttendeeType::forUser($user) : CheckinAttendeeType::Guest,
                'name' => $user ? $user->name : trim($data['name'] ?? ''),
                'institution' => $user ? null : trim($data['institution'] ?? ''),
                'phone' => $phone,
                'ip' => $ip,
                'user_agent' => $userAgent ? mb_substr($userAgent, 0, 250) : null,
            ]);

            if ($user && $checkin->attendee_type === CheckinAttendeeType::Participant) {
                $this->markSessionAttendance($session, $user);
            }

            return $checkin;
        });
    }

    protected function markSessionAttendance(LearningSession $session, User $user): void
    {
        if (! $session->classroom?->participants()->whereKey($user->id)->exists()) {
            return;
        }

        $attendance = SessionAttendance::query()->firstOrNew(['learning_session_id' => $session->id, 'user_id' => $user->id]);

        if ($attendance->exists && $attendance->status->countsAsAttended()) {
            return;
        }

        $attendance->fill([
            'submitted_at' => now(),
            'status' => AttendanceStatus::Present,
            'marked_by' => null,
            'note' => __('Absen QR tanpa login'),
        ])->save();

        event(new SessionAttendanceRecorded($attendance));
    }

    protected function ensureOpen(LearningSession $session): void
    {
        if (! filled($session->public_checkin_token)) {
            throw new InvalidArgumentException(__('Absen QR untuk acara ini tidak aktif.'));
        }

        if (! $session->public_checkin_closes_at?->gt(now())) {
            throw new InvalidArgumentException(__('Absen untuk acara ini sudah ditutup.'));
        }

        if (! $session->publicCheckinIsOpen()) {
            throw new InvalidArgumentException(__('Absen dibuka :value WITA.', ['value' => tanggal_jam($session->public_checkin_opens_at)]));
        }
    }

    protected function throttle(?string $ip): void
    {
        $key = 'public-checkin:'.($ip ?? 'unknown');

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_MINUTE)) {
            throw new InvalidArgumentException(__('Terlalu banyak percobaan. Coba lagi dalam :value detik.', ['value' => RateLimiter::availableIn($key)]));
        }

        RateLimiter::hit($key, 60);
    }
}
