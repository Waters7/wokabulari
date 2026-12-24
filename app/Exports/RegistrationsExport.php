<?php

namespace App\Exports;

use App\Models\Registration;
use App\Models\RegistrationPeriod;
use App\Support\Phone;
use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * Daftar pendaftar satu periode (dokumen berbahasa Indonesia).
 * Isian datang dari umum, jadi semua sel ditulis sebagai teks supaya tidak pernah dibaca sebagai rumus.
 */
class RegistrationsExport extends StringValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithTitle
{
    public function __construct(public RegistrationPeriod $period) {}

    public function headings(): array
    {
        return [
            'No', 'Kode', 'Waktu daftar (WITA)', 'Status', 'Kelas bahasa', 'Nama', 'No. HP', 'Email', 'Jenis kelamin', 'Tanggal lahir', 'Usia',
            'Asal', 'Jurusan/bidang', 'Pengalaman bahasa', 'Alasan mendaftar', 'Orang tua/wali', 'Hubungan', 'No. HP orang tua/wali', 'Dokumen', 'Catatan panitia', 'Akun peserta',
        ];
    }

    public function collection(): Enumerable
    {
        return $this->period->registrations()->with(['language', 'documents'])->oldest()->oldest('id')->get()->values()->map(fn (Registration $row, int $i) => [
            $i + 1,
            $row->code,
            $row->created_at?->format('d/m/Y H.i'),
            $row->status->label(),
            $row->language->name,
            $row->name,
            Phone::display($row->phone),
            $row->email ?? '',
            $row->gender->label(),
            $row->birth_date->format('d/m/Y'),
            $row->age(),
            $row->school_name,
            $row->major ?? '',
            $row->language_level->label(),
            $row->motivation ?? '',
            $row->guardian_name ?? '',
            $row->guardian_relationship?->label() ?? '',
            $row->guardian_phone ? Phone::display($row->guardian_phone) : '',
            $row->documents->pluck('label')->implode(', '),
            $row->review_note ?? '',
            $row->isEnrolled() ? 'Sudah dibuat' : '',
        ]);
    }

    public function title(): string
    {
        return 'Pendaftar';
    }
}
