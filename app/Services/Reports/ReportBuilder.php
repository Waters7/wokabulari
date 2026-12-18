<?php

namespace App\Services\Reports;

use App\Enums\MealType;
use App\Enums\ReportPeriod;
use App\Enums\ReportType;
use App\Enums\SessionPhase;
use App\Enums\SessionStatus;
use App\Models\Batch;
use App\Models\LearningSession;
use App\Models\MealDelivery;
use App\Models\MealSchedule;
use App\Models\SessionDocumentation;
use App\Models\User;
use App\Services\GradeService;
use App\Services\SessionDocumentationRule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Isi Pusat Laporan: ringkasan + satu atau beberapa tabel (lembar) yang sama untuk layar dan Excel.
 *
 * @phpstan-type Sheet array{title: string, headings: list<string>, rows: list<list<scalar|null>>, links?: list<int>}
 * @phpstan-type Report array{title: string, period: string, summary: list<array{label: string, value: string}>, sheets: list<Sheet>}
 */
class ReportBuilder
{
    public function __construct(
        protected AttendanceAnalytics $attendance,
        protected ScoreAnalytics $scores,
        protected MealAnalytics $meals,
        protected MealReceiptRoll $roll,
        protected TeachingAnalytics $teaching,
        protected SessionDocumentationRule $documentation,
    ) {}

    /**
     * @return Report
     */
    public function build(ReportType $type, ReportPeriod $period, CarbonImmutable $date, ?int $batchId, ?int $classroomId, ?int $teacherId = null): array
    {
        [$from, $to] = $period->range($date);

        return $this->between($type, $from, $to, $batchId, $classroomId, $teacherId, $period->periodLabel($date));
    }

    /**
     * Laporan untuk rentang tanggal tertentu (Pusat Laporan memotong data sampai tanggal yang dipilih).
     *
     * @return Report
     */
    public function between(ReportType $type, CarbonImmutable $from, CarbonImmutable $to, ?int $batchId, ?int $classroomId, ?int $teacherId = null, ?string $label = null): array
    {
        $filter = ReportFilter::make($from, $to, $batchId, $classroomId);

        $report = match ($type) {
            ReportType::DailyAttendance => $filter->from->eq($filter->to) ? $this->attendanceDay($filter) : $this->attendanceRecap($filter),
            ReportType::SessionAttendance => $this->sessionAttendance($filter),
            ReportType::MealReceipts => $this->mealReceipts($filter),
            ReportType::MealDeliveries => $this->mealDeliveries($filter),
            ReportType::Scores => $this->scoreRecap($filter),
            ReportType::Teaching => $this->teachingReport($filter, $teacherId),
        };

        return ['title' => $type->label(), 'period' => $label ?? ReportPeriod::rangeLabel($filter->from, $filter->to)] + $report;
    }

    protected function attendanceDay(ReportFilter $filter): array
    {
        $date = $filter->from;
        $rows = $this->attendance->roster($filter, $date);
        $status = fn (array $row) => $row['record']?->status->label()
            ?? (! $row['scheduled'] ? __('Bukan hari absen') : ($date->isToday() ? __('Belum absen') : __('Tidak absen')));

        $scheduled = $rows->where('scheduled', true);
        $attended = $scheduled->filter(fn ($row) => $row['record']?->isAttended())->count();
        $count = fn (string $label) => (string) $scheduled->filter(fn ($row) => $status($row) === $label)->count();

        return [
            'summary' => [
                ['label' => __('Wajib absen'), 'value' => (string) $scheduled->count()],
                ['label' => __('Hadir'), 'value' => $count(__('Hadir'))],
                ['label' => __('Terlambat'), 'value' => $count(__('Terlambat'))],
                ['label' => __('Izin / sakit'), 'value' => (string) ((int) $count(__('Izin')) + (int) $count(__('Sakit')))],
                ['label' => $date->isToday() ? __('Belum absen') : __('Tidak absen'), 'value' => $count($date->isToday() ? __('Belum absen') : __('Tidak absen'))],
                ['label' => __('Kehadiran'), 'value' => $this->percent($scheduled->count() ? $attended / $scheduled->count() * 100 : null)],
            ],
            'sheets' => [[
                'title' => __('Absen harian'),
                'headings' => ['No', __('Nama'), 'NIS', __('Kelas'), __('Status'), __('Jam absen'), __('Catatan')],
                'rows' => $rows->values()->map(fn (array $row, int $i) => [
                    $i + 1, $row['user']->name, $row['user']->username, ReportFilter::classLabel($row['user']), $status($row),
                    $row['record']?->checked_in_at ? jam($row['record']->checked_in_at) : null,
                    $row['record']?->reject_reason ?? $row['record']?->approval_note,
                ])->all(),
            ]],
        ];
    }

    protected function attendanceRecap(ReportFilter $filter): array
    {
        $data = $this->attendance->daily($filter);
        $statuses = ['present', 'late', 'excused', 'sick', 'absent', 'rejected', 'missing'];
        $below = $this->belowTarget($data['participants'], $filter);

        return [
            'summary' => [
                ['label' => __('Peserta'), 'value' => (string) $data['participants']->count()],
                ['label' => __('Kehadiran rata-rata'), 'value' => $this->percent($data['rate'])],
                ['label' => __('Terlambat'), 'value' => (string) $data['totals']['late']],
                ['label' => __('Izin / sakit'), 'value' => (string) ($data['totals']['excused'] + $data['totals']['sick'])],
                ['label' => __('Tidak absen'), 'value' => (string) ($data['totals']['missing'] + $data['totals']['absent'])],
                ['label' => __('Di bawah target'), 'value' => (string) $below],
            ],
            'sheets' => [
                [
                    'title' => __('Rekap per peserta'),
                    'headings' => ['No', __('Nama'), 'NIS', __('Kelas'), __('Hari absen'), ...array_map(fn ($s) => AttendanceAnalytics::label($s), $statuses), __('Kehadiran (%)')],
                    'rows' => $data['participants']->values()->map(fn (array $row, int $i) => [
                        $i + 1, $row['user']->name, $row['user']->username, ReportFilter::classLabel($row['user']), $row['expected'],
                        ...array_map(fn ($s) => $row['counts'][$s], $statuses), $row['rate'],
                    ])->all(),
                ],
                [
                    'title' => __('Rekap per hari'),
                    'headings' => [__('Tanggal'), __('Wajib absen'), ...array_map(fn ($s) => AttendanceAnalytics::label($s), $statuses), __('Kehadiran (%)')],
                    'rows' => $data['days']->filter(fn ($day) => $day['expected'] > 0)->values()->map(fn (array $day) => [
                        tanggal($day['date'], 'D, j M Y'), $day['expected'], ...array_map(fn ($s) => $day['counts'][$s], $statuses), $day['rate'],
                    ])->all(),
                ],
            ],
        ];
    }

    protected function sessionAttendance(ReportFilter $filter): array
    {
        $sessions = $this->attendance->sessions($filter);
        $names = $filter->participants()->keyBy('id');
        $expected = (int) $sessions->sum('expected');
        $attended = (int) $sessions->sum('attended');
        $statuses = ['present', 'late', 'excused', 'sick', 'absent', 'missing'];
        $docs = SessionDocumentation::query()->whereIn('learning_session_id', $sessions->map(fn ($r) => $r['session']->id))
            ->orderBy('id')->get()->groupBy(fn (SessionDocumentation $d) => $d->learning_session_id.'|'.$d->phase->value);
        $gallery = $sessions->map(fn (array $row) => $this->documentation($row['session'], $docs))->values();

        $detail = [];
        foreach ($sessions as $row) {
            $session = $row['session'];
            foreach ($names->filter(fn (User $u) => $u->classrooms->contains('id', $session->classroom_id)) as $user) {
                $attendance = $row['attendances']->get($user->id);
                $detail[] = [
                    tanggal($session->date, 'D, j M Y'), $session->classroom->name, $session->topic, $user->name,
                    $attendance ? $attendance->status->label() : __('Tidak tercatat'),
                    $attendance?->submitted_at ? jam($attendance->submitted_at) : null,
                ];
            }
        }

        return [
            'summary' => [
                ['label' => __('Sesi'), 'value' => (string) $sessions->count()],
                ['label' => __('Kehadiran rata-rata'), 'value' => $this->percent($expected ? $attended / $expected * 100 : null)],
                ['label' => __('Alpa'), 'value' => (string) $sessions->sum(fn ($r) => $r['counts']['absent'])],
                ['label' => __('Tidak tercatat'), 'value' => (string) $sessions->sum(fn ($r) => $r['counts']['missing'])],
                ['label' => __('Dokumentasi belum lengkap'), 'value' => (string) $gallery->where('incomplete', true)->count()],
            ],
            'gallery' => $gallery->all(),
            'sheets' => [
                [
                    'title' => __('Per sesi'),
                    'headings' => [__('Tanggal'), __('Jam'), __('Kelas'), __('Topik'), __('Pengajar'), __('Peserta'), __('Hadir'), __('Terlambat'), __('Izin'), __('Sakit'), __('Alpa'), __('Tidak tercatat'), __('Kehadiran (%)'), __('Dok. mulai'), __('Dok. akhir'), __('Tautan sesi')],
                    'links' => [15],
                    'rows' => $sessions->values()->map(fn (array $row, int $i) => [
                        tanggal($row['session']->date, 'D, j M Y'), $row['session']->timeRange(), $row['session']->classroom->name,
                        $row['session']->topic, $row['session']->teacher?->name, $row['expected'],
                        ...array_map(fn ($s) => $row['counts'][$s], $statuses), $row['rate'],
                        $gallery[$i]['start']['label'], $gallery[$i]['end']['label'],
                        route('teach.sessions.show', $row['session']),
                    ])->all(),
                ],
                [
                    'title' => __('Rincian peserta'),
                    'headings' => [__('Tanggal'), __('Kelas'), __('Topik'), __('Nama'), __('Status'), __('Waktu input')],
                    'rows' => $detail,
                ],
                $this->documentationSheet($gallery),
            ],
        ];
    }

    /**
     * Lembar Excel "Dokumentasi": foto pertama tiap tahap disematkan sebagai gambar kecil (kolom F & G).
     * Hanya untuk unduhan; di layar sudah ada galeri.
     *
     * @param  Collection<int, array<string, mixed>>  $gallery
     * @return array<string, mixed>
     */
    protected function documentationSheet(Collection $gallery): array
    {
        $rows = [];
        $images = [];

        foreach ($gallery->values() as $i => $item) {
            $session = $item['session'];
            $cells = [];
            $notes = [];

            foreach (SessionPhase::cases() as $offset => $phase) {
                $part = $item[$phase->value];
                $photo = $part['files']->first(fn (SessionDocumentation $doc) => $doc->isImage());

                if ($photo) {
                    $images[] = ['row' => $i, 'column' => 5 + $offset, 'doc' => $photo];
                }

                $cells[] = match (true) {
                    $photo !== null => null,
                    $part['files']->isNotEmpty() => $part['files']->map(fn (SessionDocumentation $d) => $d->original_name ?? __('Berkas'))->implode(', '),
                    default => $part['label'],
                };

                if ($part['files']->count() > 1) {
                    $notes[] = __(':phase: :count berkas (lihat di halaman sesi)', ['phase' => $phase->label(), 'count' => $part['files']->count()]);
                }
            }

            $rows[] = [
                tanggal($session->date, 'D, j M Y'), $session->timeRange(), $session->classroom->name, $session->topic, $session->teacher?->name,
                ...$cells, implode('; ', $notes) ?: null, route('teach.sessions.show', $session),
            ];
        }

        return [
            'title' => __('Dokumentasi'),
            'headings' => [__('Tanggal'), __('Jam'), __('Kelas'), __('Topik'), __('Pengajar'), __('Foto mulai sesi'), __('Foto akhir sesi'), __('Keterangan'), __('Tautan sesi')],
            'links' => [8],
            'images' => $images,
            'excel_only' => true,
            // Foto kelas hanya untuk yang boleh melihat dokumentasi semua sesi.
            'can' => 'session.view-all',
            'rows' => $rows,
        ];
    }

    /**
     * Dokumentasi foto satu sesi untuk galeri & kolom Excel: berkas per tahap dan statusnya.
     *
     * @param  Collection<string, Collection<int, SessionDocumentation>>  $docs  kunci "id sesi|tahap"
     * @return array<string, mixed>
     */
    protected function documentation(LearningSession $session, Collection $docs): array
    {
        $required = $this->documentation->required($session);
        $phases = [];

        foreach (SessionPhase::cases() as $phase) {
            $files = $docs->get($session->id.'|'.$phase->value, collect())->values();
            // Tahap sudah lewat: mulai (sesi bukan terjadwal) atau akhir (sesi selesai).
            $reached = $phase === SessionPhase::Start ? $session->status !== SessionStatus::Scheduled : $session->status === SessionStatus::Completed;
            $missing = $files->isEmpty() && $required && $reached;

            $phases[$phase->value] = [
                'files' => $files,
                'missing' => $missing,
                'label' => match (true) {
                    $files->isNotEmpty() => __('Ada (:count)', ['count' => $files->count()]),
                    $missing => __('Belum ada'),
                    default => null,
                },
            ];
        }

        return ['session' => $session, 'required' => $required, 'incomplete' => $phases['start']['missing'] || $phases['end']['missing']] + $phases;
    }

    protected function mealReceipts(ReportFilter $filter): array
    {
        $data = $this->meals->compute($filter);
        // Penerima = peserta + tim pengajar/tim kerja yang ditandai menerima konsumsi.
        $recipients = $filter->participants()->concat($data['staff'])->values();
        $names = $recipients->keyBy('id');
        $types = MealType::cases();

        $detail = [];
        foreach ($data['schedules'] as $row) {
            foreach ($row['schedule']->receipts as $receipt) {
                $detail[] = [
                    tanggal($row['schedule']->date, 'D, j M Y'), $row['schedule']->meal_type->label(), $row['schedule']->vendor?->name,
                    $names->get($receipt->user_id)?->name, jam($receipt->received_at), $receipt->proxy?->name, $receipt->note,
                ];
            }
        }

        // Yang berhak tetapi tidak menerima, beserta alasannya.
        $missed = [];
        foreach ($this->roll->build($filter, $data) as $item) {
            foreach ($item['rows'] as $row) {
                if ($row['receipt'] === null) {
                    $missed[] = [
                        tanggal($item['schedule']->date, 'D, j M Y'), $item['schedule']->meal_type->label(),
                        $row['user']->name, $row['group'], implode('; ', $row['reasons']),
                    ];
                }
            }
        }

        return [
            'summary' => [
                ['label' => __('Jadwal'), 'value' => (string) $data['schedules']->count()],
                ['label' => __('Tanda terima'), 'value' => angka($data['totals']['received'])],
                ['label' => __('Diwakilkan'), 'value' => angka($data['totals']['proxied'])],
                ['label' => __('Tidak menerima'), 'value' => angka(count($missed))],
                ['label' => __('Tim penerima'), 'value' => angka($data['staff']->count())],
                ['label' => __('Serapan'), 'value' => $this->percent($data['totals']['rate'])],
            ],
            'sheets' => [
                [
                    'title' => __('Per jadwal'),
                    'headings' => [__('Tanggal'), __('Waktu makan'), __('Vendor'), __('Dipesan'), __('Diterima dari vendor'), __('Peserta berhak'), __('Tanda terima'), __('Diwakilkan'), __('Serapan (%)')],
                    'rows' => $data['schedules']->map(fn (array $row) => [
                        tanggal($row['schedule']->date, 'D, j M Y'), $row['schedule']->meal_type->label(), $row['schedule']->vendor?->name,
                        $row['schedule']->portions_ordered, $row['schedule']->delivery?->quantityLabel(), $row['eligible'], $row['received'], $row['proxied'], $row['rate'],
                    ])->values()->all(),
                ],
                [
                    'title' => __('Per penerima'),
                    'headings' => ['No', __('Nama'), __('Kelas / tim'), ...array_map(fn (MealType $t) => $t->label(), $types), __('Total')],
                    'rows' => $recipients->map(function (User $user, int $i) use ($data, $types) {
                        $counts = $data['participants'][$user->id] ?? [];
                        $group = $data['staff']->contains('id', $user->id) ? $user->role_label : ReportFilter::classLabel($user);

                        return [$i + 1, $user->name, $group, ...array_map(fn (MealType $t) => $counts[$t->value] ?? 0, $types), array_sum($counts)];
                    })->all(),
                ],
                [
                    'title' => __('Per vendor'),
                    'headings' => [__('Vendor'), __('Jadwal'), __('Dipesan'), __('Diterima (pcs)'), __('Diterima (dos)'), __('Tanda terima')],
                    'rows' => $data['vendors']->map(fn (array $row) => [
                        $row['vendor']?->name, $row['schedules'], $row['ordered'], $row['delivered']['pcs'] ?? 0, $row['delivered']['box'] ?? 0, $row['received'],
                    ])->all(),
                ],
                [
                    'title' => __('Rincian tanda terima'),
                    'headings' => [__('Tanggal'), __('Waktu makan'), __('Vendor'), __('Nama'), __('Jam terima'), __('Diwakilkan oleh'), __('Catatan')],
                    'rows' => $detail,
                ],
                [
                    'title' => __('Tidak menerima'),
                    'headings' => [__('Tanggal'), __('Waktu makan'), __('Nama'), __('Kelas / tim'), __('Alasan')],
                    'rows' => $missed,
                ],
            ],
        ];
    }

    /** Input tim konsumsi berlaku untuk semua peserta (tidak difilter kelas). */
    protected function mealDeliveries(ReportFilter $filter): array
    {
        $schedules = MealSchedule::query()->with(['vendor', 'delivery.reporter'])->withCount('receipts')
            ->whereDateBetween('date', $filter->from->toDateString(), $filter->to->toDateString())
            ->orderBy('date')->orderBy('starts_at')->get();
        $inputs = $schedules->filter(fn (MealSchedule $s) => $s->delivery !== null)->values();

        $vendors = $inputs->groupBy('vendor_id')->map(fn (Collection $rows) => [
            $rows->first()->vendor?->name, $rows->count(),
            (int) $rows->filter(fn ($s) => $s->delivery->unit->value === 'pcs')->sum(fn ($s) => $s->delivery->quantity),
            (int) $rows->filter(fn ($s) => $s->delivery->unit->value === 'box')->sum(fn ($s) => $s->delivery->quantity),
            (int) $rows->sum('receipts_count'),
        ])->sortBy(fn ($row) => $row[0])->values()->all();

        $noPhoto = $inputs->filter(fn (MealSchedule $s) => ! $s->delivery->menu_photo_path && ! $s->delivery->total_photo_path)->count();

        return [
            'summary' => [
                ['label' => __('Input'), 'value' => (string) $inputs->count()],
                ['label' => __('Jadwal belum diinput'), 'value' => (string) ($schedules->count() - $inputs->count())],
                ['label' => __('Vendor'), 'value' => (string) count($vendors)],
                ['label' => __('Tanda terima'), 'value' => angka($inputs->sum('receipts_count'))],
                ['label' => __('Input tanpa foto'), 'value' => (string) $noPhoto],
            ],
            'meal_gallery' => $inputs->all(),
            'sheets' => [
                [
                    'title' => __('Input konsumsi'),
                    'headings' => [__('Tanggal'), __('Waktu makan'), __('Vendor'), __('Jumlah'), __('Satuan'), __('Menu'), __('Jam siap'), __('Tempat'), __('Diinput oleh'), __('Waktu input'), __('Tanda terima'), __('Selisih')],
                    'rows' => $inputs->map(fn (MealSchedule $s) => [
                        tanggal($s->date, 'D, j M Y'), $s->meal_type->label(), $s->vendor?->name, $s->delivery->quantity, $s->delivery->unit->label(),
                        str_replace("\n", ', ', trim($s->delivery->menu)), jam($s->delivery->ready_at), $s->delivery->location,
                        $s->delivery->reporter?->name, tanggal_jam($s->delivery->updated_at), $s->receipts_count, $s->delivery->quantity - $s->receipts_count,
                    ])->all(),
                ],
                [
                    'title' => __('Per vendor'),
                    'headings' => [__('Vendor'), __('Jumlah input'), __('Total pcs'), __('Total dos'), __('Tanda terima')],
                    'rows' => $vendors,
                ],
                $this->mealPhotoSheet($inputs),
            ],
        ];
    }

    /**
     * Lembar Excel "Foto konsumsi": foto menu & foto total tiap input disematkan sebagai gambar kecil (kolom F & G).
     *
     * @param  Collection<int, MealSchedule>  $inputs  jadwal yang sudah diinput
     * @return array<string, mixed>
     */
    protected function mealPhotoSheet(Collection $inputs): array
    {
        $rows = [];
        $images = [];

        foreach ($inputs->values() as $i => $schedule) {
            /** @var MealDelivery $delivery */
            $delivery = $schedule->delivery;
            $cells = [];

            foreach (['menu', 'total'] as $offset => $kind) {
                if ($delivery->photoPath($kind)) {
                    $images[] = ['row' => $i, 'column' => 5 + $offset, 'thumbnail' => fn () => $delivery->thumbnailPath($kind)];
                }
                $cells[] = $delivery->photoPath($kind) ? null : __('Belum ada');
            }

            $rows[] = [
                tanggal($schedule->date, 'D, j M Y'), $schedule->meal_type->label(), $schedule->vendor?->name, $delivery->quantityLabel(),
                str_replace("\n", ', ', trim($delivery->menu)), ...$cells, $delivery->reporter?->name,
            ];
        }

        return [
            'title' => __('Foto konsumsi'),
            'headings' => [__('Tanggal'), __('Waktu makan'), __('Vendor'), __('Jumlah'), __('Menu'), __('Foto menu'), __('Foto total'), __('Diinput oleh')],
            'images' => $images,
            'excel_only' => true,
            'rows' => $rows,
        ];
    }

    protected function scoreRecap(ReportFilter $filter): array
    {
        $rows = $this->scores->perParticipant($filter);
        $passing = $this->passingScore($filter);
        $scored = $rows->whereNotNull('overall');

        $sheets = [[
            'title' => __('Rekap nilai'),
            'headings' => ['No', __('Nama'), 'NIS', __('Kelas'), __('Sesi'), __('Tugas'), __('Quiz'), __('Penilaian periodik'), 'Rata-rata', __('Predikat')],
            'rows' => $rows->values()->map(fn (array $row, int $i) => [
                $i + 1, $row['user']->name, $row['user']->username, ReportFilter::classLabel($row['user']),
                $row['session'], $row['assignment'], $row['quiz'], $row['periodic'], $row['overall'], $row['grade'],
            ])->all(),
        ]];

        // Rentang lebih dari satu minggu (mis. bulanan): tambah rincian per minggu.
        $weeks = $filter->weeks();
        if (count($weeks) > 1) {
            $weekly = collect($weeks)->map(fn (CarbonImmutable $week) => $this->scores->perParticipant($filter->between($week->max($filter->from), $week->endOfWeek()->min($filter->to)))->keyBy(fn ($row) => $row['user']->id));
            $sheets[] = [
                'title' => __('Per minggu'),
                'headings' => ['No', __('Nama'), __('Kelas'), ...array_map(fn (CarbonImmutable $w) => __('Minggu :date', ['date' => tanggal($w->max($filter->from), 'j M')]), $weeks), __('Rata-rata bulan')],
                'rows' => $rows->values()->map(fn (array $row, int $i) => [
                    $i + 1, $row['user']->name, ReportFilter::classLabel($row['user']),
                    ...$weekly->map(fn (Collection $week) => $week->get($row['user']->id)['overall'] ?? null)->all(), $row['overall'],
                ])->all(),
            ];
        }

        return [
            'summary' => [
                ['label' => __('Peserta dinilai'), 'value' => $scored->count().' / '.$rows->count()],
                ['label' => 'Rata-rata', 'value' => $this->number(GradeService::average($scored->pluck('overall')))],
                ['label' => __('Tertinggi'), 'value' => $this->number($scored->max('overall'))],
                ['label' => __('Di bawah :count', ['count' => angka($passing)]), 'value' => (string) $scored->filter(fn ($row) => $row['overall'] < $passing)->count()],
            ],
            'sheets' => $sheets,
        ];
    }

    protected function teachingReport(ReportFilter $filter, ?int $teacherId): array
    {
        $rows = $this->teaching->rows($filter, $teacherId);
        $summary = $this->teaching->perTeacher($rows);
        $hours = fn (float $value) => round($value, 2);

        return [
            'summary' => [
                ['label' => __('Pengajar'), 'value' => (string) $summary->count()],
                ['label' => __('Sesi'), 'value' => (string) $summary->sum('sessions')],
                ['label' => __('Hadir mengajar'), 'value' => (string) $summary->sum('present')],
                ['label' => __('Tidak tercatat'), 'value' => (string) $summary->sum('not_recorded')],
                ['label' => __('Jam mengajar'), 'value' => $this->number($summary->sum('hours') ?: null)],
            ],
            'sheets' => [
                [
                    'title' => __('Rekap per pengajar'),
                    'headings' => ['No', __('Pengajar'), 'NIP', __('Kelas'), __('Sesi'), __('Hadir'), __('Kode tanpa peserta'), __('Tidak tercatat'), __('Jam mengajar'), __('Rata-rata peserta hadir')],
                    'rows' => $summary->values()->map(fn (array $row, int $i) => [
                        $i + 1, $row['teacher']->name, $row['teacher']->username, $row['classes'], $row['sessions'], $row['present'],
                        $row['no_participants'], $row['not_recorded'], $hours($row['hours']), $row['avg_attended'],
                    ])->all(),
                ],
                [
                    'title' => __('Rincian sesi'),
                    'headings' => [__('Tanggal'), __('Jam'), __('Kelas'), __('Topik'), __('Pengajar'), __('Status'), __('Kode dibuat'), __('Peserta hadir'), __('Peserta kelas'), __('Jam dihitung')],
                    'rows' => $rows->map(fn (array $row) => [
                        tanggal($row['session']->date, 'D, j M Y'), $row['session']->timeRange(), $row['session']->classroom->name, $row['session']->topic,
                        $row['teacher']->name, $row['status']->label(), $row['code_at'] ? jam($row['code_at']) : null,
                        $row['attended'], $row['expected'], $hours($row['hours']),
                    ])->all(),
                ],
            ],
        ];
    }

    /** @param Collection<int, array{rate: ?float, user: User}> $participants */
    protected function belowTarget(Collection $participants, ReportFilter $filter): int
    {
        $target = (float) (Batch::query()->find($filter->batchId)?->attendance_target ?? 80);

        return $participants->filter(fn ($row) => $row['rate'] !== null && $row['rate'] < $target)->count();
    }

    protected function passingScore(ReportFilter $filter): float
    {
        return (float) (Batch::query()->find($filter->batchId)?->passing_score ?? 70);
    }

    protected function percent(?float $value): string
    {
        return $value === null ? '–' : angka($value, 1).'%';
    }

    protected function number(?float $value): string
    {
        return $value === null ? '–' : angka($value, 1);
    }
}
