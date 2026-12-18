<?php

namespace App\Enums;

enum EvaluationQuestionType: string
{
    case Likert = 'likert';
    case Choice = 'choice';
    case Text = 'text';

    public function label(): string
    {
        return match ($this) {
            self::Likert => __('Skala 1–5'),
            self::Choice => __('Pilihan ganda'),
            self::Text => __('Isian'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Likert => 'amber',
            self::Choice => 'sky',
            self::Text => 'zinc',
        };
    }

    /** Label skala Likert 1–5. @return array<int, string> */
    public static function likertLabels(): array
    {
        return [1 => __('Sangat buruk'), 2 => __('Buruk'), 3 => __('Cukup'), 4 => __('Baik'), 5 => __('Sangat baik')];
    }
}
