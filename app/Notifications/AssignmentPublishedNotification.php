<?php

namespace App\Notifications;

use App\Models\Assignment;

class AssignmentPublishedNotification extends WokabulariNotification
{
    protected string $icon = 'clipboard-document-check';

    public function __construct(public Assignment $assignment) {}

    public function title(): string
    {
        return __('Tugas baru: :this', ['this' => $this->assignment->title]);
    }

    public function body(): string
    {
        return __('Tenggat :due_at WITA. Ayo kumpulkan sebelum tenggat!', ['due_at' => tanggal_jam($this->assignment->due_at)]);
    }

    public function url(): ?string
    {
        return route('assignments.show', $this->assignment);
    }
}
