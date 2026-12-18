<?php

namespace App\Notifications;

use App\Models\Quiz;

class QuizPublishedNotification extends WokabulariNotification
{
    protected string $icon = 'pencil-square';

    public function __construct(public Quiz $quiz) {}

    public function title(): string
    {
        return __(':this baru: :this_2', ['this' => $this->quiz->type->label(), 'this_2' => $this->quiz->title]);
    }

    public function body(): string
    {
        $window = $this->quiz->opens_at ? __('Dibuka :opens_at', ['opens_at' => tanggal_jam($this->quiz->opens_at)]) : __('Sudah bisa dikerjakan');

        return __(':window · :duration_minutes menit.', ['window' => $window, 'duration_minutes' => $this->quiz->duration_minutes]);
    }

    public function url(): ?string
    {
        return route('quizzes.index');
    }
}
