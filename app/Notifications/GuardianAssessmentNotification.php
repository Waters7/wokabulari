<?php

namespace App\Notifications;

use App\Models\Assessment;
use Illuminate\Support\Facades\Route;

/**
 * Ke wali: nilai bulanan anak sudah terbit.
 */
class GuardianAssessmentNotification extends WokabulariNotification
{
    protected string $icon = 'chart-bar';

    protected string $level = 'success';

    protected bool $viaWhatsApp = true;

    public function __construct(public Assessment $assessment) {}

    public function title(): string
    {
        return __('Nilai bulanan :this terbit', ['this' => $this->assessment->user->name]);
    }

    public function body(): string
    {
        return __('Rata-rata :average (predikat :grade). Lihat masukan pengajar di portal wali.', ['average' => angka($this->assessment->average), 'grade' => $this->assessment->grade]);
    }

    public function url(): ?string
    {
        return Route::has('guardian.grades') ? route('guardian.grades', ['anak' => $this->assessment->user_id]) : null;
    }
}
