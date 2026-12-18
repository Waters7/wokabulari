<?php

namespace App\Enums;

/**
 * Jenis izin keluar asrama (SPEC 3.16).
 */
enum ExitPermitType: string
{
    case Temporary = 'temporary';
    case HomeVisit = 'home_visit';
    case Overnight = 'overnight';
    case Emergency = 'emergency';

    public function label(): string
    {
        return match ($this) {
            self::Temporary => __('Keluar sementara'),
            self::HomeVisit => __('Pulang ke rumah'),
            self::Overnight => __('Menginap'),
            self::Emergency => __('Darurat'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Temporary => 'sky',
            self::HomeVisit => 'indigo',
            self::Overnight => 'violet',
            self::Emergency => 'red',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
