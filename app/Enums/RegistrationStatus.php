<?php

namespace App\Enums;

/**
 * Hasil seleksi pendaftar kelas magang.
 */
enum RegistrationStatus: string
{
    case Submitted = 'submitted';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => __('Menunggu seleksi'),
            self::Accepted => __('Diterima'),
            self::Rejected => __('Belum diterima'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Submitted => 'amber',
            self::Accepted => 'green',
            self::Rejected => 'zinc',
        };
    }
}
