<?php

namespace App\Notifications;

use App\Enums\ReviewStatus;
use App\Models\LeaveRequest;

class LeaveRequestReviewed extends WokabulariNotification
{
    public function __construct(public LeaveRequest $leave)
    {
        $approved = $leave->status === ReviewStatus::Approved;
        $this->level = $approved ? 'success' : 'warning';
        $this->icon = $approved ? 'check-circle' : 'x-circle';
    }

    public function title(): string
    {
        return $this->leave->type->label().' '.strtolower($this->leave->status->label());
    }

    public function body(): string
    {
        $text = __('Pengajuan :this tanggal :period_label :this_2.', ['this' => $this->leave->type->label(), 'period_label' => $this->leave->periodLabel(), 'this_2' => $this->leave->status->label()]);

        return $this->leave->review_note ? __(':text Catatan: :review_note', ['text' => $text, 'review_note' => $this->leave->review_note]) : $text;
    }

    public function url(): ?string
    {
        return route('leave.index');
    }
}
