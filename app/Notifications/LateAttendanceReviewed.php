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
        return 'Absen terlambat '.strtolower($this->request->status->label());
    }

    public function body(): string
    {
        $text = $this->request->status === ReviewStatus::Approved
            ? 'Pengajuan absen terlambat '.tanggal($this->request->date, 'l, j M').' disetujui. Absen tercatat Terlambat.'
            : 'Pengajuan absen terlambat '.tanggal($this->request->date, 'l, j M').' ditolak.';

        return $this->request->review_note ? $text.' Catatan: '.$this->request->review_note : $text;
    }

    public function url(): ?string
    {
        return route('attendance.daily');
    }
}
