<?php

namespace App\Notifications;

use App\Enums\ReviewStatus;
use App\Models\LateAttendanceRequest;

/** Ke peserta: hasil peninjauan pengajuan absen terlambat. */
class LateAttendanceReviewed extends WokabulariNotification
{
    public function __construct(public LateAttendanceRequest $request)
    {
        $approved = $request->status === ReviewStatus::Approved;
        $this->level = $approved ? 'success' : 'warning';
        $this->icon = $approved ? 'check-circle' : 'x-circle';
    }

    public function title(): string
    {
        return __('Absen terlambat :this', ['this' => strtolower($this->request->status->label())]);
    }

    public function body(): string
    {
        $text = $this->request->status === ReviewStatus::Approved
            ? __('Pengajuan absen terlambat :date disetujui. Absen tercatat Terlambat.', ['date' => tanggal($this->request->date, 'l, j M')])
            : __('Pengajuan absen terlambat :date ditolak.', ['date' => tanggal($this->request->date, 'l, j M')]);

        return $this->request->review_note ? __(':text Catatan: :review_note', ['text' => $text, 'review_note' => $this->request->review_note]) : $text;
    }

    public function url(): ?string
    {
        return route('attendance.daily');
    }
}
