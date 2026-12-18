<?php

namespace App\Notifications;

use App\Enums\ReviewStatus;
use App\Models\GamificationRule;

/**
 * Hasil tinjauan komponen poin yang diajukan pengajar.
 */
class PointComponentReviewedNotification extends WokabulariNotification
{
    public function __construct(public GamificationRule $component)
    {
        $approved = $component->status === ReviewStatus::Approved;
        $this->icon = $approved ? 'check-circle' : 'x-circle';
        $this->level = $approved ? 'success' : 'danger';
    }

    public function title(): string
    {
        return __('Komponen poin :this: :this_2', ['this' => mb_strtolower($this->component->status->label()), 'this_2' => $this->component->name]);
    }

    public function body(): string
    {
        return $this->component->status === ReviewStatus::Approved
            ? __('Sudah bisa diberikan ke peserta kelas Anda (:points_label poin).', ['points_label' => $this->component->pointsLabel()])
            : __('Alasan: :value', ['value' => ($this->component->review_note ?: '–')]);
    }

    public function url(): ?string
    {
        return route('teach.points');
    }
}
