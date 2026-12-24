<?php

namespace App\Actions\Registrations;

use App\Enums\RegistrationStatus;
use App\Models\Registration;
use App\Models\User;
use InvalidArgumentException;

/**
 * Keputusan seleksi: diterima, belum diterima, atau dikembalikan ke menunggu seleksi.
 */
class ReviewRegistration
{
    public function handle(Registration $registration, RegistrationStatus $status, User $actor, ?string $note = null): Registration
    {
        if ($registration->isEnrolled()) {
            throw new InvalidArgumentException(__('Akun peserta sudah dibuat, jadi keputusan tidak bisa diubah.'));
        }

        $pending = $status === RegistrationStatus::Submitted;
        $registration->update([
            'status' => $status,
            'review_note' => filled($note) ? trim($note) : null,
            'reviewed_by' => $pending ? null : $actor->id,
            'reviewed_at' => $pending ? null : now(),
        ]);

        return $registration;
    }
}
