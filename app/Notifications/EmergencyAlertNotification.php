<?php

namespace App\Notifications;

use App\Models\HealthReport;

/**
 * Tombol DARURAT: notifikasi prioritas tinggi ke semua petugas asrama & kesehatan (SPEC 3.18).
 */
class EmergencyAlertNotification extends WokabulariNotification
{
    protected string $icon = 'exclamation-triangle';

    protected string $level = 'danger';

    protected bool $viaWhatsApp = true;

    public function __construct(public HealthReport $report) {}

    public function title(): string
    {
        return 'DARURAT: '.$this->report->user->name;
    }

    public function body(): string
    {
        $user = $this->report->user;
        $where = __(':value, kamar :value_2', ['value' => ($this->report->dormitory?->name ?? __('Asrama ?')), 'value_2' => ($this->report->room?->number ?? '?')]);
        $allergies = $user->profile?->hasAllergies() ? __(' Alergi: :allergies.', ['allergies' => $user->profile->allergies]) : '';

        return __('Butuh bantuan segera di :where. HP: :value.:allergies', ['where' => $where, 'value' => ($user->phone ?: '-'), 'allergies' => $allergies]);
    }

    public function url(): ?string
    {
        return route('health.show', $this->report);
    }
}
