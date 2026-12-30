<?php

namespace App\Notifications;

use App\Models\Quiz;

/**
 * Pengajar me-reset pengerjaan quiz: peserta boleh mengerjakan ulang.
 */
class QuizRetakeNotification extends WokabulariNotification
{
    protected string $icon = 'arrow-path';

    public function __construct(public Quiz $quiz) {}

    public function title(): string
    {
        return __('Silakan kerjakan ulang: :this', ['this' => $this->quiz->title]);
    }

    public function body(): string
    {
        return __('Pengajar membuka kembali :this ini untukmu:value.', ['this' => strtolower($this->quiz->type->label()), 'value' => ($this->quiz->closes_at ? __(' sampai :date', ['date' => tanggal_jam($this->quiz->closes_at)]) : '')]);
    }

    public function url(): ?string
    {
        return route('quizzes.index');
    }
}
