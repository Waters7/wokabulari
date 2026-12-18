<?php

namespace App\Notifications;

use App\Models\LearningSession;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Ke wali: anak tercatat alpa pada sesi kelas.
 */
class ChildAbsentNotification extends WokabulariNotification
{
    protected string $icon = 'calendar-days';

    protected string $level = 'warning';

    protected bool $viaWhatsApp = true;

    public function __construct(public User $participant, public LearningSession $session) {}

    public function title(): string
    {
        return __(':this tidak hadir di kelas', ['this' => $this->participant->name]);
    }

    public function body(): string
    {
        return __('Sesi ":topic" :date pukul :start_time WITA tercatat alpa (tanpa izin).', ['topic' => $this->session->topic, 'date' => tanggal($this->session->date, 'l, j F'), 'start_time' => $this->session->start_time]);
    }

    public function url(): ?string
    {
        return Route::has('guardian.attendance') ? route('guardian.attendance', ['anak' => $this->participant->id]) : null;
    }
}
