<?php

namespace App\Enums;

/**
 * Status pengajuan yang ditinjau petugas (izin kelas, dll.).
 */
enum ReviewStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Menunggu'),
            self::Approved => __('Disetujui'),
            self::Rejected => __('Ditolak'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Approved => 'green',
            self::Rejected => 'red',
        };
    }
}
