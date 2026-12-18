<?php

namespace App\Enums;

/**
 * Kehadiran pengajar pada satu sesi: hadir bila membuat kode kehadiran dan ada peserta yang hadir.
 */
enum TeachingStatus: string
{
    case Present = 'present';
    case NoParticipants = 'no_participants';
    case NotRecorded = 'not_recorded';
    case Upcoming = 'upcoming';

    public function label(): string
    {
        return match ($this) {
            self::Present => __('Hadir'),
            self::NoParticipants => __('Kode dibuat, belum ada peserta'),
            self::NotRecorded => __('Tidak tercatat'),
            self::Upcoming => __('Belum dimulai'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Present => 'green',
            self::NoParticipants => 'amber',
            self::NotRecorded => 'red',
            self::Upcoming => 'zinc',
        };
    }
}
