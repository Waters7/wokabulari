<?php

namespace App\Enums;

/**
 * Keadaan periode pendaftaran, dihitung dari tanggal buka dan tutup.
 */
enum RegistrationPhase: string
{
    case Draft = 'draft';
    case Upcoming = 'upcoming';
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Belum dijadwalkan'),
            self::Upcoming => __('Akan dibuka'),
            self::Open => __('Sedang dibuka'),
            self::Closed => __('Sudah ditutup'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'zinc',
            self::Upcoming => 'amber',
            self::Open => 'green',
            self::Closed => 'zinc',
        };
    }
}
