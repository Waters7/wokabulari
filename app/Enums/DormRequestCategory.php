<?php

namespace App\Enums;

/**
 * Kategori keluhan/permintaan asrama (SPEC 3.17).
 */
enum DormRequestCategory: string
{
    case BrokenFacility = 'broken_facility';
    case Cleanliness = 'cleanliness';
    case Supplies = 'supplies';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::BrokenFacility => __('Fasilitas rusak'),
            self::Cleanliness => __('Kebersihan'),
            self::Supplies => __('Perlengkapan'),
            self::Other => __('Lainnya'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::BrokenFacility => 'red',
            self::Cleanliness => 'green',
            self::Supplies => 'sky',
            self::Other => 'zinc',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
