<?php

namespace App\Enums;

/**
 * Tampilan bacaan (pinyin/romaji) pada soal.
 */
enum ReadingDisplay: string
{
    case Ruby = 'ruby';
    case Hidden = 'hidden';
    case Tap = 'tap';

    public function label(): string
    {
        return match ($this) {
            self::Ruby => __('Di atas teks'),
            self::Hidden => __('Disembunyikan'),
            self::Tap => __('Muncul saat diketuk'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Ruby => 'green',
            self::Hidden => 'zinc',
            self::Tap => 'amber',
        };
    }
}
