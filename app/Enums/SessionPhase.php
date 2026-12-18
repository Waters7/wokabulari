<?php

namespace App\Enums;

/** Saat dokumentasi kelas diambil. */
enum SessionPhase: string
{
    case Start = 'start';
    case End = 'end';

    public function label(): string
    {
        return match ($this) {
            self::Start => __('Mulai sesi'),
            self::End => __('Akhir sesi'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Start => 'green',
            self::End => 'blue',
        };
    }
}
