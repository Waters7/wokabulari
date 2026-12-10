<?php

use App\Actions\Quizzes\ImportQuestions;
use App\Actions\Quizzes\ImportQuiz;
use App\Enums\QuestionType;
use App\Enums\QuizStatus;
use App\Enums\QuizType;
use App\Enums\ResultVisibility;
use App\Exports\QuizImportTemplate;
use App\Models\Classroom;
use App\Models\LearningSession;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(fn () => Notification::fake());

/**
 * Isi templat resmi lalu simpan ke berkas sementara.
 *
 * @param  array<string, mixed>  $settings  kunci lembar Pengaturan => isi
 * @param  list<list<mixed>>  $rows  baris lembar Soal sesuai QuizImportTemplate::HEADINGS
 */
function filledQuizTemplate(array $settings, array $rows): string
{
    $book = (new QuizImportTemplate)->build();
    $sheet = $book->getSheetByName('Pengaturan');
    foreach (QuizImportTemplate::SETTINGS as $i => [$key]) {
        if (array_key_exists($key, $settings)) {
            $sheet->setCellValue('B'.($i + 2), $settings[$key]);
        }
    }
    $book->getSheetByName('Soal')->fromArray($rows, null, 'A2', true);

    $path = tempnam(sys_get_temp_dir(), 'quiz-test-').'.xlsx';
    (new Xlsx($book))->save($path);

    return $path;
}

function quizUpload(string $path): UploadedFile
{
    return UploadedFile::fake()->createWithContent('pretest.xlsx', file_get_contents($path));
}

/** @return list<list<mixed>> */
function sampleQuizRows(): array
{
    return [
        [1, 'Bagian A', 'pg', 'Nurse artinya …', '', 'Dokter', 'Perawat', 'Pasien', '', '', 'B', 2, 'Nurse = perawat'],
        [2, 'Bagian A', 'bs', 'Doctor artinya dokter.', '', '', '', '', '', '', 'benar', '', ''],
        [3, 'Bagian A', 'isian', 'Bahasa Inggris "pasien" …', '', '', '', '', '', '', 'patient|a patient', 1, ''],
        [4, 'Bagian B', 'jodoh', 'Jodohkan.', '', '', '', '', '', '', '医生=dokter|护士=perawat', 3, ''],
        [5, 'Bagian B', 'nada', '马', 'ma', '', '', '', '', '', 3, 1, ''],
        [6, 'Bagian C', 'esai', 'Ceritakan tugas caregiver.', '', '', '', '', '', '', '', 5, 'Acuan'],
    ];
}

test('templat import quiz bisa diunduh pengajar dan berisi lembar petunjuk, pengaturan, soal, contoh', function () {
    $classroom = Classroom::factory()->create();

    $response = $this->actingAs($classroom->teacher)->get(route('teach.quizzes.template'))->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('templat-import-quiz.xlsx');

    $book = IOFactory::load($response->getFile()->getPathname());
    expect($book->getSheetNames())->toBe(['Petunjuk', 'Pengaturan', 'Soal', 'Contoh'])
        ->and($book->getSheetByName('Soal')->rangeToArray('A1:M1')[0])->toBe(QuizImportTemplate::HEADINGS)
        ->and($book->getSheetByName('Pengaturan')->getCell('A2')->getValue())->toBe('judul')
        ->and(collect($book->getSheetByName('Soal')->getDataValidationCollection())->first()->getFormula1())->toContain('menyimak');

    $this->actingAs(User::factory()->participant()->create())->get(route('teach.quizzes.template'))->assertForbidden();
});

test('lembar Contoh di templat bisa langsung diimport tanpa kesalahan', function () {
    $classroom = Classroom::factory()->create();
    $book = (new QuizImportTemplate)->build();
    $book->getSheetByName('Pengaturan')->setCellValue('B2', 'Contoh lengkap');
    // Salin contoh ke lembar Soal.
    $book->getSheetByName('Soal')->fromArray($book->getSheetByName('Contoh')->rangeToArray('A2:M9'), null, 'A2', true);
    $path = tempnam(sys_get_temp_dir(), 'quiz-test-').'.xlsx';
    (new Xlsx($book))->save($path);

    $result = app(ImportQuiz::class)->handle($classroom, $classroom->teacher, $path);

    expect($result['errors'])->toBe([])
        ->and($result['quiz']->questions()->count())->toBe(8)
        ->and($result['warnings'])->toHaveCount(1); // soal menyimak belum punya audio
});

test('import Excel membuat pretest draf beserta bank soal, urutan, bagian, poin, dan kunci jawaban', function () {
    $classroom = Classroom::factory()->withParticipants(2)->create();
    $session = LearningSession::factory()->for($classroom)->create(['teacher_id' => $classroom->teacher_id]);
    $path = filledQuizTemplate(['judul' => 'Pre-test: Memandikan Lansia', 'jenis' => 'Pre-test', 'durasi_menit' => 15, 'aspek' => 'kosakata'], sampleQuizRows());

    Livewire::actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->call('openImport')
        ->set('importForm.classroom_id', $classroom->id)
        ->set('importForm.learning_session_id', $session->id)
        ->set('importForm.opens_at', '2026-12-11T08:00')
        ->set('importForm.closes_at', '2026-12-11T09:00')
        ->set('importFile', quizUpload($path))
        ->call('importQuiz')
        ->assertHasNoErrors()
        ->assertSet('importErrors', [])
        ->assertRedirect();

    $quiz = Quiz::sole();
    expect($quiz->title)->toBe('Pre-test: Memandikan Lansia')
        ->and($quiz->type)->toBe(QuizType::Pretest)
        ->and($quiz->status)->toBe(QuizStatus::Draft)
        ->and($quiz->learning_session_id)->toBe($session->id)
        ->and($quiz->duration_minutes)->toBe(15)
        ->and($quiz->max_attempts)->toBe(1)
        ->and($quiz->result_visibility)->toBe(ResultVisibility::AfterClose)
        ->and($quiz->opens_at->format('Y-m-d H:i'))->toBe('2026-12-11 08:00')
        ->and(session('status'))->toContain('6 soal');

    $questions = $quiz->questions()->with('options')->get();
    expect($questions->pluck('body')->all())->toBe(array_column(sampleQuizRows(), 3))
        ->and($questions->pluck('pivot.section')->all())->toBe(['Bagian A', 'Bagian A', 'Bagian A', 'Bagian B', 'Bagian B', 'Bagian C'])
        ->and($questions->pluck('points')->map(fn ($p) => (float) $p)->all())->toBe([2.0, 1.0, 1.0, 3.0, 1.0, 5.0])
        ->and($questions[0]->options->firstWhere('is_correct', true)->body)->toBe('Perawat')
        ->and($questions[1]->options->firstWhere('is_correct', true)->body)->toBe('Benar')
        ->and($questions[4]->options->firstWhere('is_correct', true)->body)->toBe('3')
        ->and($questions[5]->type)->toBe(QuestionType::Essay);

    $bank = QuestionBank::sole();
    expect($bank->name)->toBe('Pre-test: Memandikan Lansia')
        ->and($bank->language_id)->toBe($classroom->language_id)
        ->and($bank->teacher_id)->toBe($classroom->teacher_id);

    Notification::assertNothingSent();
});

test('satu baris salah membatalkan seluruh import dan semua kesalahan ditampilkan', function () {
    $classroom = Classroom::factory()->create();
    $rows = sampleQuizRows();
    $rows[1][2] = 'pilihan aneh';
    $rows[2][10] = '';
    $rows[3][11] = 'dua';
    $path = filledQuizTemplate(['judul' => '', 'jenis' => 'ujian'], $rows);

    Livewire::actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->call('openImport')
        ->set('importForm.classroom_id', $classroom->id)
        ->set('importFile', quizUpload($path))
        ->call('importQuiz')
        ->assertNoRedirect()
        ->assertSee('Belum ada yang disimpan');

    $result = app(ImportQuiz::class)->handle($classroom, $classroom->teacher, $path);
    expect($result['quiz'])->toBeNull()
        ->and(implode("\n", $result['errors']))->toContain('jenis')->toContain('judul');

    // Pengaturan benar, soal salah: semua baris salah disebut, tidak ada yang tersimpan.
    $path = filledQuizTemplate(['judul' => 'Kuis 1', 'jenis' => 'quiz'], $rows);
    $result = app(ImportQuiz::class)->handle($classroom, $classroom->teacher, $path);

    expect($result['quiz'])->toBeNull()
        ->and($result['errors'])->toHaveCount(3)
        ->and($result['errors'][0])->toStartWith('Soal baris 3:')
        ->and($result['errors'][1])->toStartWith('Soal baris 4:')
        ->and($result['errors'][2])->toStartWith('Soal baris 5:')
        ->and(Quiz::count())->toBe(0)
        ->and(QuestionBank::count())->toBe(0)
        ->and(Question::count())->toBe(0);
});

test('berkas bukan templat, lembar soal kosong, dan soal menyimak tanpa audio ditangani dengan pesan jelas', function () {
    $classroom = Classroom::factory()->create();

    $plain = tempnam(sys_get_temp_dir(), 'quiz-test-').'.xlsx';
    $book = new Spreadsheet;
    $book->getActiveSheet()->fromArray([['tipe', 'soal'], ['pg', 'Apa?']]);
    (new Xlsx($book))->save($plain);
    expect(app(ImportQuiz::class)->handle($classroom, $classroom->teacher, $plain)['errors'][0])->toContain('Pengaturan');

    $empty = filledQuizTemplate(['judul' => 'Kosong'], []);
    expect(app(ImportQuiz::class)->handle($classroom, $classroom->teacher, $empty)['errors'])->toBe(['Lembar "Soal" belum berisi soal.']);

    $listening = filledQuizTemplate(['judul' => 'Menyimak', 'jenis' => 'posttest'], [
        [1, '', 'menyimak', 'Dengarkan. Apa yang diminta?', '', 'Air', 'Obat', '', '', '', 'a', '', ''],
    ]);
    $result = app(ImportQuiz::class)->handle($classroom, $classroom->teacher, $listening);
    expect($result['quiz']->type)->toBe(QuizType::Posttest)
        ->and($result['warnings'][0])->toContain('belum punya audio');
});

test('pengajar hanya bisa mengimport ke kelas dan sesi miliknya', function () {
    $classroom = Classroom::factory()->create();
    $other = Classroom::factory()->create();
    $otherSession = LearningSession::factory()->for($other)->create(['teacher_id' => $other->teacher_id]);
    $path = filledQuizTemplate(['judul' => 'Kuis'], sampleQuizRows());

    Livewire::actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->call('openImport')
        ->set('importForm.classroom_id', $other->id)
        ->set('importFile', quizUpload($path))
        ->call('importQuiz')
        ->assertForbidden();

    Livewire::actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->call('openImport')
        ->set('importForm.classroom_id', $classroom->id)
        ->set('importForm.learning_session_id', $otherSession->id)
        ->set('importFile', quizUpload($path))
        ->call('importQuiz')
        ->assertHasErrors('importForm.learning_session_id');

    Livewire::actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->call('openImport')
        ->set('importForm.classroom_id', $classroom->id)
        ->set('importForm.closes_at', '2026-01-01T08:00')
        ->call('importQuiz')
        ->assertHasErrors(['importFile', 'importForm.closes_at']);

    expect(Quiz::count())->toBe(0);
});

test('baris contoh lama di impor bank soal tetap bisa memakai huruf besar dan titik pada jawaban', function () {
    $bank = QuestionBank::factory()->create();
    $result = app(ImportQuestions::class)->handle($bank, [
        ['tipe' => '', 'soal' => 'Nurse?', 'opsi_a' => 'Dokter', 'opsi_b' => 'Perawat', 'jawaban' => 'B.'],
    ]);

    expect($result['created'])->toBe(1)
        ->and($bank->questions()->first()->options->firstWhere('is_correct', true)->body)->toBe('Perawat');
});
