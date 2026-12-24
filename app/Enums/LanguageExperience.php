<?php

namespace App\Enums;

/**
 * Pengalaman belajar bahasa yang dipilih pendaftar.
 */
enum LanguageExperience: string
{
    case None = 'none';
    case Basic = 'basic';
    case Certified = 'certified';

    public function label(): string
    {
        return match ($this) {
            self::None => __('Belum pernah belajar'),
            self::Basic => __('Pernah belajar dasar'),
            self::Certified => __('Punya sertifikat'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::None => 'zinc',
            self::Basic => 'sky',
            self::Certified => 'green',
        };
    }
}
