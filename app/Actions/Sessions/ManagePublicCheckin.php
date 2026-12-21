<?php

namespace App\Actions\Sessions;

use App\Models\LearningSession;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Buka, ubah jam, atau tutup absen QR tanpa login pada sebuah sesi.
 */
class ManagePublicCheckin
{
    /**
     * Bawaan: sepanjang hari sesi, 06.00–23.59 WITA.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function defaultWindow(LearningSession $session): array
    {
        $day = Carbon::parse($session->date->toDateString());

        return [$day->copy()->setTime(6, 0), $day->copy()->setTime(23, 59)];
    }

    public function open(LearningSession $session, CarbonInterface $opensAt, CarbonInterface $closesAt): LearningSession
    {
        $session->forceFill([
            'public_checkin_token' => $session->public_checkin_token ?: Str::random(32),
            'public_checkin_opens_at' => $opensAt,
            'public_checkin_closes_at' => $closesAt,
        ])->save();

        activity('sesi')->performedOn($session)->causedBy(auth()->user())
            ->withProperties(['buka' => $opensAt->toDateTimeString(), 'tutup' => $closesAt->toDateTimeString()])->log('Absen QR tanpa login dibuka');

        return $session;
    }

    /** Tutup sekarang. Token tetap disimpan agar QR yang sudah dicetak menampilkan "sudah ditutup". */
    public function close(LearningSession $session): LearningSession
    {
        $session->forceFill(['public_checkin_closes_at' => now()])->save();

        activity('sesi')->performedOn($session)->causedBy(auth()->user())->log('Absen QR tanpa login ditutup');

        return $session;
    }
}
