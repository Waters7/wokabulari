<?php

use App\Actions\Quizzes\ManageQuiz;
use App\Actions\Quizzes\SaveQuestion;
use App\Enums\AttemptStatus;
use App\Enums\QuizStatus;
use App\Enums\QuizType;
use App\Models\Classroom;
use App\Models\LearningSession;
use App\Models\QuestionBank;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    // Kamis, 17 Desember 2026 (WITA)
    $this->travelTo(Carbon::parse('2026-12-17 10:00'));
});

/** @return array{0: Classroom, 1: LearningSession} */
function sessionForQuiz(): array
{
    $classroom = Classroom::factory()->withParticipants(1)->create();
    $session = LearningSession::factory()->for($classroom)->create([
        'teacher_id' => $classroom->teacher_id, 'topic' => 'Merawat Lansia', 'date' => '2026-12-19', 'start_time' => '08:00', 'end_time' => '10:00',
    ]);

    return [$classroom, $session];
}

test('halaman sesi: tab Quiz & test berisi quiz sesi itu, urut pretest–quiz–posttest, dengan tombol buat dan import', function () {
    [$classroom, $session] = sessionForQuiz();
    Quiz::factory()->for($classroom)->type(QuizType::Posttest)->create(['title' => 'Posttest Lansia', 'learning_session_id' => $session->id]);
    Quiz::factory()->for($classroom)->type(QuizType::Pretest)->create(['title' => 'Pretest Lansia', 'learning_session_id' => $session->id]);
    Quiz::factory()->for($classroom)->create(['title' => 'Quiz Sesi Lain']);

    Livewire::withQueryParams(['tab' => 'quiz'])->actingAs($classroom->teacher)->test('pages::teach.session-show', ['session' => $session])
        ->assertSee('Quiz & test (2)');

    Livewire::actingAs($classroom->teacher)->test('session.quizzes-panel', ['session' => $session])
        ->assertSeeInOrder(['Tambah ke sesi ini', 'Pretest Lansia', 'Posttest Lansia'])
        ->assertDontSee('Quiz Sesi Lain')
        ->assertSeeHtml('href="'.e(route('teach.quizzes.index', ['buat' => 'pretest', 'sesi' => $session->id])).'"')
        ->assertSeeHtml('href="'.e(route('teach.quizzes.index', ['impor' => 1, 'sesi' => $session->id])).'"')
        ->assertSeeHtml('href="'.route('teach.quizzes.show', Quiz::firstWhere('title', 'Pretest Lansia')).'"');
});

test('halaman sesi: pimpinan melihat daftar quiz tanpa tombol buat; tab kosong memberi arahan', function () {
    [$classroom, $session] = sessionForQuiz();

    Livewire::actingAs($classroom->teacher)->test('session.quizzes-panel', ['session' => $session])
        ->assertSee('Belum ada quiz atau test di sesi ini')
        ->assertSee('Buat pretest, posttest, atau quiz');

    Quiz::factory()->for($classroom)->type(QuizType::Pretest)->create(['title' => 'Pretest Lansia', 'learning_session_id' => $session->id]);
    $leader = User::factory()->leader()->create();

    Livewire::actingAs($leader)->test('session.quizzes-panel', ['session' => $session])
        ->assertSee('Pretest Lansia')
        ->assertDontSee('Tambah ke sesi ini')
        ->assertDontSeeHtml('href="'.route('teach.quizzes.show', Quiz::firstWhere('title', 'Pretest Lansia')).'"');
});

test('tombol Pretest dari sesi membuka form dengan kelas, sesi, jenis, jadwal sesi, dan judul terisi', function () {
    [$classroom, $session] = sessionForQuiz();

    $component = Livewire::withQueryParams(['buat' => 'pretest', 'sesi' => $session->id])->actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->assertSet('showForm', true)
        ->assertSet('form.classroom_id', $classroom->id)
        ->assertSet('form.learning_session_id', $session->id)
        ->assertSet('form.type', 'pretest')
        ->assertSet('form.title', 'Pretest: Merawat Lansia')
        ->assertSet('form.result_visibility', 'after_close')
        ->assertSet('form.opens_at', '2026-12-19T08:00')
        ->assertSet('form.closes_at', '2026-12-19T10:00')
        ->assertSee('Diisi dari jenis dan topik sesi');

    $component->call('save')->assertHasNoErrors();

    $quiz = Quiz::sole();
    expect($quiz->learning_session_id)->toBe($session->id)
        ->and($quiz->type)->toBe(QuizType::Pretest)
        ->and($quiz->status)->toBe(QuizStatus::Draft)
        ->and($quiz->title)->toBe('Pretest: Merawat Lansia');
    $component->assertRedirect(route('teach.quizzes.show', ['quiz' => $quiz, 'tab' => 'soal']));
});

test('judul usulan ikut berganti selama belum diketik sendiri', function () {
    [$classroom, $session] = sessionForQuiz();
    $other = LearningSession::factory()->for($classroom)->create(['teacher_id' => $classroom->teacher_id, 'topic' => 'Komunikasi', 'date' => '2026-12-21']);

    Livewire::withQueryParams(['buat' => 'pretest', 'sesi' => $session->id])->actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->set('form.type', 'posttest')
        ->assertSet('form.title', 'Posttest: Merawat Lansia')
        ->set('form.learning_session_id', $other->id)
        ->assertSet('form.title', 'Posttest: Komunikasi')
        ->set('form.title', 'Ujian Akhir Komunikasi')
        ->set('form.type', 'quiz')
        ->assertSet('form.title', 'Ujian Akhir Komunikasi')
        ->set('form.learning_session_id', '')
        ->assertSet('form.title', 'Ujian Akhir Komunikasi');
});

test('Import Excel dari sesi membuka form import dengan kelas dan sesi terisi; sesi milik pengajar lain diabaikan', function () {
    [$classroom, $session] = sessionForQuiz();

    Livewire::withQueryParams(['impor' => 1, 'sesi' => $session->id])->actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->assertSet('showImport', true)
        ->assertSet('importForm.classroom_id', $classroom->id)
        ->assertSet('importForm.learning_session_id', $session->id);

    [, $foreign] = sessionForQuiz();
    Livewire::withQueryParams(['buat' => 'quiz', 'sesi' => $foreign->id])->actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->assertSet('showForm', true)
        ->assertSet('form.classroom_id', $classroom->id)
        ->assertSet('form.learning_session_id', '')
        ->assertSet('form.title', '');
});

test('form quiz: pengaturan jarang dipakai dilipat, terbuka sendiri bila ada kesalahan di dalamnya', function () {
    [$classroom] = sessionForQuiz();

    Livewire::actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->call('create')
        ->assertSee(['Pengaturan lain', '1× percobaan · lulus 70% · hasil: langsung setelah dikumpulkan · soal diacak'])
        ->assertSet('showMore', false)
        ->assertSeeHtml('x-show="more" x-cloak')
        ->set('form.title', 'Quiz Kosakata')
        ->set('form.passing_score', 150)
        ->call('save')
        ->assertHasErrors('form.passing_score')
        ->assertSet('showMore', true)
        ->assertSee('Nilai lulus (%)');
});

test('tautan ?ubah membuka pengaturan quiz', function () {
    [$classroom] = sessionForQuiz();
    $quiz = Quiz::factory()->for($classroom)->create(['title' => 'Quiz Lama']);

    Livewire::withQueryParams(['ubah' => $quiz->id])->actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->assertSet('showForm', true)
        ->assertSet('editingId', $quiz->id)
        ->assertSet('form.title', 'Quiz Lama');
});

test('quiz draf: langkah isi soal → cek poin & jadwal → terbitkan, dengan tautan ke sesinya', function () {
    [$classroom, $session] = sessionForQuiz();
    $quiz = Quiz::factory()->for($classroom)->type(QuizType::Pretest)->create([
        'title' => 'Pretest: Merawat Lansia', 'status' => QuizStatus::Draft, 'learning_session_id' => $session->id,
        'opens_at' => '2026-12-19 08:00', 'closes_at' => '2026-12-19 10:00',
    ]);
    $show = fn () => Livewire::actingAs($classroom->teacher)->test('pages::teach.quiz-show', ['quiz' => $quiz->fresh()]);

    $show()->assertSee(['Masih draf, belum terlihat peserta.', 'Isi soal', 'Tambah dari bank soal atau tulis soal baru.', 'Cek poin & jadwal', 'Terbitkan'])
        ->assertDontSee('Selesai:')
        ->assertDontSeeHtml('data-test="draft-publish"')
        ->assertSeeHtml('href="'.e(route('teach.sessions.show', ['session' => $session, 'tab' => 'quiz'])).'"')
        ->assertSeeHtml('href="'.e(route('teach.quizzes.index', ['ubah' => $quiz->id])).'"')
        ->assertSee('Sesi 19 Des · Merawat Lansia');

    $bank = QuestionBank::factory()->create(['language_id' => $classroom->language_id]);
    $question = app(SaveQuestion::class)->handle($bank, ['type' => 'multiple_choice', 'body' => 'Apa?', 'points' => 2, 'options' => [['body' => 'A', 'is_correct' => true], ['body' => 'B']]]);
    app(ManageQuiz::class)->addQuestions($quiz, [$question->id]);

    $show()->assertSee(['1 soal di quiz ini.', 'Total 2,0 poin · 19 Des 2026 08.00 – 19 Des 2026 10.00.'])
        ->assertSeeHtml('data-test="draft-publish"')
        ->assertDontSee('Waktu tutup sudah lewat');

    $quiz->update(['closes_at' => '2026-12-16 10:00', 'opens_at' => '2026-12-16 08:00']);
    $show()->assertSee('Waktu tutup sudah lewat. Ubah jadwal sebelum menerbitkan.');

    $quiz->update(['closes_at' => '2026-12-19 10:00']);
    $show()->call('publish')->assertDontSeeHtml('data-test="draft-steps"');
    expect($quiz->fresh()->status)->toBe(QuizStatus::Published);
});

test('Pengaturan dari halaman quiz kembali ke halaman quiz setelah disimpan; dari daftar tetap di daftar', function () {
    [$classroom] = sessionForQuiz();
    $quiz = Quiz::factory()->for($classroom)->create(['title' => 'Quiz Lama']);

    Livewire::withQueryParams(['ubah' => $quiz->id])->actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->set('form.title', 'Quiz Baru')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('teach.quizzes.show', $quiz));
    expect($quiz->fresh()->title)->toBe('Quiz Baru');

    Livewire::actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->call('edit', $quiz->id)
        ->set('form.title', 'Quiz Lagi')
        ->call('save')
        ->assertHasNoErrors()
        ->assertNoRedirect()
        ->assertSet('showForm', false);
});

test('tulis soal baru di halaman quiz: tersimpan di bank baru bernama quiz dan langsung masuk quiz', function () {
    [$classroom] = sessionForQuiz();
    $quiz = Quiz::factory()->for($classroom)->create(['title' => 'Quiz Anatomi', 'status' => QuizStatus::Draft]);
    $othersBank = QuestionBank::factory()->create(['language_id' => $classroom->language_id, 'teacher_id' => User::factory()->teacher()->create()->id]);

    $component = Livewire::actingAs($classroom->teacher)->test('pages::teach.quiz-show', ['quiz' => $quiz])
        ->assertSee('Tulis soal baru')
        ->call('openWrite')
        ->assertSet('showWrite', true)
        ->assertSet('qform.bank', 'new')
        ->call('saveWrite')
        ->assertHasErrors(['qform.body'])
        ->set('qform.body', 'Tulang paha disebut?')
        ->set('qform.options.0.body', 'Tibia')
        ->set('qform.options.1.body', 'Femur')
        ->set('qform.options.2.body', 'Ulna')
        ->set('qform.correct_index', 1)
        ->call('removeWriteOption', 3)
        ->set('qform.points', 2)
        ->call('saveWrite', true)
        ->assertHasNoErrors()
        ->assertSet('showWrite', true)
        ->assertSet('qform.body', '');

    $bank = QuestionBank::firstWhere('name', 'Quiz Anatomi');
    expect($bank->teacher_id)->toBe($classroom->teacher_id)
        ->and($quiz->questions()->count())->toBe(1);
    $first = $quiz->questions()->with('options')->first();
    expect($first->options->pluck('body')->all())->toBe(['Tibia', 'Femur', 'Ulna'])
        ->and($first->options->firstWhere('is_correct', true)->body)->toBe('Femur');

    // Soal berikutnya ke bank yang sama, tanpa membuat bank baru lagi.
    $component->assertSet('qform.bank', (string) $bank->id)
        ->set('qform.type', 'short_answer')
        ->set('qform.body', 'Tulang betis disebut?')
        ->set('qform.accepted_answers.0', 'Fibula')
        ->call('saveWrite')
        ->assertHasNoErrors()
        ->assertSet('showWrite', false);
    expect(QuestionBank::where('name', 'Quiz Anatomi')->count())->toBe(1)
        ->and($quiz->questions()->count())->toBe(2)
        ->and($bank->questions()->count())->toBe(2);

    // Bank milik pengajar lain tidak bisa dipakai.
    $component->call('openWrite')
        ->set('qform.type', 'true_false')
        ->set('qform.body', 'Jantung punya empat ruang.')
        ->set('qform.bank', (string) $othersBank->id)
        ->call('saveWrite')
        ->assertHasErrors(['qform.bank']);
    expect($othersBank->questions()->count())->toBe(0)
        ->and($quiz->questions()->count())->toBe(2);
});

test('tulis soal: tidak bisa setelah quiz dikerjakan peserta', function () {
    [$classroom] = sessionForQuiz();
    $quiz = Quiz::factory()->for($classroom)->create(['title' => 'Quiz Terkunci']);
    $quiz->attempts()->create(['user_id' => $classroom->participants()->first()->id, 'started_at' => now(), 'expires_at' => now()->addHour(), 'status' => AttemptStatus::InProgress]);

    Livewire::actingAs($classroom->teacher)->test('pages::teach.quiz-show', ['quiz' => $quiz])
        ->assertDontSeeHtml('data-test="quiz-write-open"')
        ->set('qform', ['type' => 'essay', 'body' => 'Jelaskan.', 'reading' => '', 'points' => 1, 'explanation' => '', 'options' => [], 'correct_index' => 0, 'accepted_answers' => [''], 'correct_bool' => '1', 'bank' => 'new'])
        ->call('saveWrite');

    expect($quiz->questions()->count())->toBe(0)
        ->and(QuestionBank::where('name', 'Quiz Terkunci')->exists())->toBeFalse();
});
