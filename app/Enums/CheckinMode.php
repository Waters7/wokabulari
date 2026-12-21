<?php

namespace App\Enums;

/**
 * Cara hadir pada absen QR acara.
 */
enum CheckinMode: string
{
    case Onsite = 'onsite';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::Onsite => __('Onsite'),
            self::Online => __('Online'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Onsite => 'teal',
            self::Online => 'violet',
        };
    }
}
