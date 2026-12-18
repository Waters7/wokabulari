<?php

namespace App\Notifications;

use App\Models\Assignment;

class AssignmentReminderNotification extends WokabulariNotification
{
    protected string $icon = 'clock';

    protected string $level = 'warning';

    protected bool $viaWhatsApp = true;

    public function __construct(public Assignment $assignment, public string $window) {}

    public function title(): string
    {
        return $this->window === 'day' ? __('Tenggat tugas besok') : __('Tenggat tugas 2 jam lagi');
    }

    public function body(): string
    {
        return __(':value:due_at WITA. Ayo kumpulkan sebelum tenggat!', ['value' => "{$this->assignment->title} — tenggat ", 'due_at' => tanggal_jam($this->assignment->due_at)]);
    }

    public function url(): ?string
    {
        return route('assignments.show', $this->assignment);
    }
}
