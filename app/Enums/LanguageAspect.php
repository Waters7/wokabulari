<?php

namespace App\Enums;

enum LanguageAspect: string
{
    case Listening = 'listening';
    case Speaking = 'speaking';
    case Reading = 'reading';
    case Writing = 'writing';
    case Vocabulary = 'vocabulary';
    case Grammar = 'grammar';
    case Attitude = 'attitude';
    case Participation = 'participation';

    public function label(): string
    {
        return match ($this) {
            self::Listening => __('Menyimak'),
            self::Speaking => __('Berbicara'),
            self::Reading => __('Membaca'),
            self::Writing => __('Menulis'),
            self::Vocabulary => __('Kosakata'),
            self::Grammar => __('Tata bahasa'),
            self::Attitude => __('Sikap'),
            self::Participation => __('Partisipasi'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Listening => 'sky',
            self::Speaking => 'rose',
            self::Reading => 'indigo',
            self::Writing => 'violet',
            self::Vocabulary => 'emerald',
            self::Grammar => 'amber',
            self::Attitude => 'teal',
            self::Participation => 'lime',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $a) => [$a->value => $a->label()])->all();
    }
}
