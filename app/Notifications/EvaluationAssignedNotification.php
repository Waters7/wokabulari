<?php

namespace App\Notifications;

use App\Models\ProgramEvaluation;

/**
 * Survei baru atau pengingat menjelang tenggat.
 */
class EvaluationAssignedNotification extends WokabulariNotification
{
    public function __construct(public ProgramEvaluation $evaluation, public bool $reminder = false)
    {
        $this->icon = $evaluation->category->icon();
        $this->level = $reminder ? 'warning' : 'info';
        $this->viaWhatsApp = true;
    }

    public function title(): string
    {
        return ($this->reminder ? __('Pengingat survei: ') : __('Survei baru: ')).$this->evaluation->title;
    }

    public function body(): string
    {
        return __('Isi sebelum :closes_at WITA. :value', ['closes_at' => tanggal_jam($this->evaluation->closes_at), 'value' => ($this->evaluation->is_anonymous ? __('Jawaban bersifat anonim.') : '')]);
    }

    public function url(): ?string
    {
        return route('evaluations.fill', $this->evaluation);
    }
}
