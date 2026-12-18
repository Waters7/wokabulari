<?php

namespace App\Enums;

enum AttemptStatus: string
{
    case InProgress = 'in_progress';
    case Submitted = 'submitted';
    case NeedsGrading = 'needs_grading';
    case Graded = 'graded';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => __('Sedang dikerjakan'),
            self::Submitted => __('Dikumpulkan'),
            self::NeedsGrading => __('Perlu dinilai'),
            self::Graded => __('Dinilai'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::InProgress => 'blue',
            self::Submitted => 'sky',
            self::NeedsGrading => 'amber',
            self::Graded => 'green',
        };
    }

    public function isFinished(): bool
    {
        return $this !== self::InProgress;
    }
}
