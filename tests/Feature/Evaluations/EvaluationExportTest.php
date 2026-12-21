<?php

use App\Actions\Evaluations\SubmitEvaluation;
use App\Exports\ReportExport;
use App\Models\Batch;
use App\Models\Classroom;
use App\Models\EvaluationQuestion;
use App\Models\ProgramEvaluation;
use App\Services\Evaluations\EvaluationReport;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Activitylog\Models\Activity;

/** Survei berisi skala, pilihan ganda, dan isian; dua peserta sudah mengisi. */
function exportSurvey(bool $anonymous = true): array
{
    $classroom = Classroom::factory()->withParticipants(3)->create(['batch_id' => Batch::factory()->create(['is_active' => true])->id]);
    $evaluation = ProgramEvaluation::factory()->published()->forBatch($classroom->batch)->create(['title' => 'Evaluasi Penutupan', 'is_anonymous' => $anonymous]);
    $kelas = EvaluationQuestion::factory()->for($evaluation, 'evaluation')->create(['aspect' => 'Ruang kelas', 'sort_order' => 1]);
    $wifi = EvaluationQuestion::factory()->choice()->for($evaluation, 'evaluation')->create(['aspect' => 'Fasilitas', 'sort_order' => 2]);
    $saran = EvaluationQuestion::factory()->text()->for($evaluation, 'evaluation')->create(['aspect' => 'Saran', 'sort_order' => 3, 'is_required' => false]);
    $evaluation = $evaluation->fresh('questions');

    [$first, $second] = $classroom->participants->sortBy('name')->values()->all();
    app(SubmitEvaluation::class)->handle($evaluation, $first, [$kelas->id => 5, $wifi->id => 'Cepat', $saran->id => 'Tambah kipas angin']);
    app(SubmitEvaluation::class)->handle($evaluation, $second, [$kelas->id => 3, $wifi->id => 'Sering putus', $saran->id => 'Air galon sering habis']);

    return [$classroom, $evaluation->fresh(['questions', 'batches']), $first, $second];
}

test('rekap unduhan berisi aspek, skala, pilihan ganda, dan jawaban terbuka tanpa identitas responden', function () {
    [$classroom, $evaluation] = exportSurvey();

    $report = app(EvaluationReport::class)->build($evaluation);
    [$aspek, $skala, $pilihan, $isian] = $report['sheets'];

    expect($report['title'])->toBe('Hasil Survei: Evaluasi Penutupan')
        ->and($report['summary'][0])->toBe(['label' => 'Partisipasi', 'value' => '2 dari 3 (66,7%)'])
        ->and(collect($report['summary'])->firstWhere('label', 'Identitas responden')['value'])->toBe('Anonim')
        // Rata-rata (5 + 3) / 2 = 4 → indeks 75.
        ->and($aspek['rows'][0])->toBe([1, 'Ruang kelas', 2, 4.0, 75.0, 'Baik'])
        ->and($skala['rows'][0])->toBe([1, 'Ruang kelas', 'Kebersihan dan kenyamanan ruang kelas', 'Semua responden', 2, 4.0, 75.0, 0, 0, 1, 0, 1])
        ->and($pilihan['rows'])->toContain([2, 'Bagaimana kecepatan Wi-Fi di lokasi kelas?', 'Cepat', 1, 50.0])
        ->and($pilihan['rows'])->toContain([2, 'Bagaimana kecepatan Wi-Fi di lokasi kelas?', 'Kadang lambat', 0, 0.0])
        ->and($isian['headings'])->toBe(['#', 'Aspek', 'Pertanyaan', 'Jawaban'])
        // Urut abjad, bukan urutan kirim, agar tidak bisa dirangkai antarpertanyaan.
        ->and(array_column($isian['rows'], 3))->toBe(['Air galon sering habis', 'Tambah kipas angin']);

    $flat = json_encode($report);
    foreach ($classroom->participants as $participant) {
        expect($flat)->not->toContain($participant->name);
    }
});

test('survei tidak anonim menampilkan kolom penulis pada jawaban terbuka', function () {
    [, $evaluation, $first] = exportSurvey(anonymous: false);

    $isian = collect(app(EvaluationReport::class)->build($evaluation)['sheets'])->firstWhere('title', 'Jawaban terbuka');

    expect($isian['headings'])->toBe(['#', 'Aspek', 'Pertanyaan', 'Jawaban', 'Penulis'])
        ->and($isian['rows'])->toContain([3, 'Saran', 'Saran perbaikan fasilitas', 'Tambah kipas angin', $first->name]);
});

test('tim kerja dan pimpinan mengunduh hasil survei sebagai Excel dan PDF; pengajar tidak bisa', function () {
    Excel::fake();
    [, $evaluation] = exportSurvey();
    $file = 'hasil-survei-evaluasi-penutupan-'.now()->format('Y-m-d');

    $this->actingAs(programAdmin())->get(route('manage.evaluations.excel', $evaluation))->assertOk();
    Excel::assertDownloaded($file.'.xlsx', function (ReportExport $export) {
        [$aspek, , , $isian] = array_map(fn ($sheet) => $sheet->array(), $export->sheets());

        return str_contains($aspek[0][0], 'Hasil Survei: Evaluasi Penutupan')
            && $aspek[5] === ['No', 'Aspek', 'Jumlah penilaian', 'Rata-rata (1–5)', 'Indeks (0–100)', 'Kategori']
            && $isian[6][3] === 'Air galon sering habis';
    });

    $this->actingAs(leader())->get(route('manage.evaluations.pdf', $evaluation))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertDownload($file.'.pdf');

    expect(Activity::query()->where('description', 'Mengunduh hasil survei')->count())->toBe(2);

    $this->actingAs(teacher())->get(route('manage.evaluations.excel', $evaluation))->assertForbidden();
    $this->actingAs(teacher())->get(route('manage.evaluations.pdf', $evaluation))->assertForbidden();
});

test('halaman hasil survei menampilkan tombol unduh untuk pimpinan tanpa tombol ubah', function () {
    [, $evaluation] = exportSurvey();

    $this->actingAs(leader())->get(route('manage.evaluations.show', $evaluation))
        ->assertOk()
        ->assertSee(route('manage.evaluations.excel', $evaluation))
        ->assertSee(route('manage.evaluations.pdf', $evaluation))
        ->assertDontSee(route('manage.evaluations.edit', $evaluation));
});
