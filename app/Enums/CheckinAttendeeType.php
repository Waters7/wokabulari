<?php

namespace App\Enums;

use App\Models\User;

/**
 * Jenis hadirin pada absen QR tanpa login.
 */
enum CheckinAttendeeType: string
{
    case Participant = 'participant';
    case Teacher = 'teacher';
    case Staff = 'staff';
    case Guardian = 'guardian';
    case Guest = 'guest';

    public function label(): string
    {
        return match ($this) {
            self::Participant => __('Peserta'),
            self::Teacher => __('Pengajar'),
            self::Staff => __('Panitia/staf'),
            self::Guardian => __('Orang tua/wali'),
            self::Guest => __('Tamu'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Participant => 'emerald',
            self::Teacher => 'green',
            self::Staff => 'amber',
            self::Guardian => 'zinc',
            self::Guest => 'sky',
        };
    }

    public static function forUser(User $user): self
    {
        return match (true) {
            $user->hasRole(Role::Participant->value) => self::Participant,
            $user->hasRole(Role::Teacher->value) => self::Teacher,
            $user->hasRole(Role::Guardian->value) => self::Guardian,
            default => self::Staff,
        };
    }
}
