<?php

namespace App\Notifications;

use App\Models\Assessment;

class AssessmentPublishedNotification extends WokabulariNotification
{
    protected string $icon = 'chart-bar';

    protected string $level = 'success';

    public function __construct(public Assessment $assessment) {}

    public function title(): string
    {
        return __('Penilaian :this terbit', ['this' => strtolower($this->assessment->period_type->label())]);
    }

    public function body(): string
    {
        return __(':period_label: rata-rata :count (predikat :grade).', ['period_label' => $this->assessment->periodLabel(), 'count' => angka($this->assessment->average, 1), 'grade' => $this->assessment->grade]);
    }

    public function url(): ?string
    {
        return route('grades.index');
    }
}
