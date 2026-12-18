<?php

namespace App\Enums;

enum SessionStatus: string
{
    case Scheduled = 'scheduled';
    case Ongoing = 'ongoing';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => __('Terjadwal'),
            self::Ongoing => __('Berlangsung'),
            self::Completed => __('Selesai'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Scheduled => 'zinc',
            self::Ongoing => 'green',
            self::Completed => 'blue',
            self::Cancelled => 'red',
        };
    }
}
