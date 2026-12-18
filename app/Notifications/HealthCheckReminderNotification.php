<?php

namespace App\Notifications;

use App\Models\HealthReportAction;

class HealthCheckReminderNotification extends WokabulariNotification
{
    protected string $icon = 'clock';

    protected string $level = 'warning';

    public function __construct(public HealthReportAction $action) {}

    public function title(): string
    {
        return __('Jadwal pantau: :this', ['this' => $this->action->report->user->name]);
    }

    public function body(): string
    {
        return __('Pemantauan kondisi dijadwalkan pukul :next_check_at WITA.', ['next_check_at' => jam($this->action->next_check_at)]);
    }

    public function url(): ?string
    {
        return route('health.show', $this->action->report);
    }
}
