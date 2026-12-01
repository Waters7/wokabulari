<?php

namespace App\Notifications;

use App\Models\LateAttendanceRequest;
use Illuminate\Support\Str;

/** Ke pengajar kelas & admin program: ada pengajuan absen terlambat yang perlu ditinjau. */
class LateAttendanceRequested extends WokabulariNotification
{
    protected string $icon = 'clock';

    protected string $level = 'warning';

    public function __construct(public LateAttendanceRequest $request) {}

    public function title(): string
    {
        return 'Pengajuan absen terlambat';
    }

    public function body(): string
    {
        $warnings = $this->request->warnings ? ' (ada peringatan)' : '';

        return "{$this->request->user->name} mengajukan absen terlambat ".tanggal($this->request->date, 'l, j M')."{$warnings}: ".Str::limit($this->request->reason, 120);
    }

    public function url(): ?string
    {
        return route('manage.attendance.index', ['date' => $this->request->date->toDateString()]);
    }
}
