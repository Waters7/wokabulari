<?php

namespace App\Enums;

enum MaterialVisibility: string
{
    case Immediate = 'immediate';
    case Scheduled = 'scheduled';
    case AfterSession = 'after_session';

    public function label(): string
    {
        return match ($this) {
            self::Immediate => __('Langsung'),
            self::Scheduled => __('Terjadwal'),
            self::AfterSession => __('Setelah sesi selesai'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Immediate => 'green',
            self::Scheduled => 'amber',
            self::AfterSession => 'blue',
        };
    }
}
