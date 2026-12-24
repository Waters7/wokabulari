<?php

namespace App\Exports;

use App\Models\LearningSession;
use App\Models\SessionCheckin;
use App\Support\Phone;
use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * Daftar hadir absen QR tanpa login (dokumen berbahasa Indonesia).
 * Isian datang dari umum, jadi semua sel ditulis sebagai teks supaya tidak pernah dibaca sebagai rumus.
 */
class SessionCheckinsExport extends StringValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithTitle
{
    public function __construct(public LearningSession $session) {}

    public function headings(): array
    {
        return ['No', 'Waktu (WITA)', 'Nama', 'Instansi', 'Jabatan', 'Cara hadir', 'Jenis', 'No. HP'];
    }

    public function collection(): Enumerable
    {
        return $this->session->checkins()->oldest()->get()->values()->map(fn (SessionCheckin $checkin, int $i) => [
            $i + 1,
            $checkin->created_at->format('d/m/Y H.i'),
            $checkin->name,
            $checkin->institution ?? '',
            $checkin->position ?? '',
            $checkin->attendance_mode->label(),
            $checkin->attendee_type->label(),
            Phone::display($checkin->phone),
        ]);
    }

    public function title(): string
    {
        return 'Daftar hadir';
    }
}
