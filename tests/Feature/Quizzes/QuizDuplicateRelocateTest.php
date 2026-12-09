<?php

use App\Actions\Assessments\ManageComponents;
use App\Actions\Quizzes\ManageQuiz;
use App\Actions\Quizzes\SaveQuestion;
use App\Enums\AttemptStatus;
use App\Enums\ComponentSource;
use App\Enums\QuizStatus;
use App\Enums\QuizType;
use App\Models\Classroom;
use App\Models\LearningSession;
use App\Models\QuestionBank;
use App\Models\Quiz;
use App\Models\SessionAssessmentComponent;
use App\Models\SessionScore;
use App\Services\QuizAnalytics;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(fn () => Notification::fake());

/**
 * Pretest dua soal (poin 4 dan 6, bagian A/B) yang ditautkan ke sesi pertama dari dua sesi kelas.
 *
 * @return array{0: Classroom, 1: Quiz, 2: LearningSession, 3: LearningSession}
 */
function pretestWithSessions(): array
{
    $classroom = Classroom::factory()->withParticipants(2)->create();
    [$first, $second] = LearningSession::factory()->for($classroom)->count(2)->create(['teacher_id' => $classroom->teacher_id])->all();
    $bank = QuestionBank::factory()->create(['language_id' => $classroom->language_id]);
    $save = app(SaveQuestion::class);
    $ids = collect(['Satu?', 'Dua?'])->map(fn ($body) => $save->handle($bank, ['type' => 'multiple_choice', 'body' => $body, 'points' => 1, 'options' => [
        ['body' => 'Benar', 'is_correct' => true], ['body' => 'Salah'],
    ]])->id)->all();

    $quiz = Quiz::factory()->for($classroom)->type(QuizType::Pretest)->create([
        'title' => 'Pre-test: Kerjasama', 'learning_session_id' => $first->id, 'duration_minutes' => 15, 'passing_score' => 75, 'instructions' => 'Pilih satu.',
    ]);
    $manage = app(ManageQuiz::class);
    $manage->addQuestions($quiz, [$ids[0]], 'Bagian A');
    $manage->addQuestions($quiz, [$ids[1]], 'Bagian B');
    $manage->updatePivot($quiz, $ids[0], 4, 'Bagian A');
    $manage->updatePivot($quiz, $ids[1], 6, 'Bagian B');

    return [$classroom, $quiz->fresh(), $first, $second];
}

/** Nilai peserta yang sudah dinilai, lalu komponen sesinya disinkronkan seperti saat attempt selesai. */
function gradeQuiz(Quiz $quiz, array $percentages): void
{
    foreach ($quiz->classroom->participants as $i => $participant) {
        $quiz->attempts()->create(['user_id' => $participant->id, 'started_at' => now(), 'expires_at' => now(), 'submitted_at' => now(),
            'status' => AttemptStatus::Graded, 'percentage' => $percentages[$i], 'score' => $percentages[$i] / 10, 'max_score' => 10]);
    }
    app(ManageQuiz::class)->syncSessionComponent($quiz);
}

function quizComponents(Quiz $quiz)
{
    return SessionAssessmentComponent::query()->where('source', ComponentSource::Quiz)->where('source_id', $quiz->id)->get();
}

test('duplikat menyalin soal, poin, bagian, dan pengaturan menjadi draf; pengerjaan tidak ikut', function () {
    [$classroom, $quiz, $first, $second] = pretestWithSessions();
    gradeQuiz($quiz, [60, 80]);

    $copy = app(ManageQuiz::class)->duplicate($quiz, $classroom->teacher, [
        'type' => 'posttest', 'title' => 'Post-test: Kerjasama', 'learning_session_id' => $second->id,
        'opens_at' => '2026-12-09 14:00', 'closes_at' => '2026-12-09 15:00',
    ]);

    expect($copy->id)->not->toBe($quiz->id)
        ->and($copy->status)->toBe(QuizStatus::Draft)
        ->and($copy->type)->toBe(QuizType::Posttest)
        ->and($copy->learning_session_id)->toBe($second->id)
        ->and($copy->opens_at->format('Y-m-d H:i'))->toBe('2026-12-09 14:00')
        ->and($copy->only(['duration_minutes', 'passing_score', 'instructions']))->toEqual($quiz->only(['duration_minutes', 'passing_score', 'instructions']))
        ->and($copy->questions->pluck('id')->all())->toBe($quiz->questions->pluck('id')->all())
        ->and($copy->questions->map(fn ($q) => [(float) $q->pivot->points, $q->pivot->section])->all())->toBe([[4.0, 'Bagian A'], [6.0, 'Bagian B']])
        ->and($copy->totalPoints())->toEqual(10)
        ->and($copy->attempts()->count())->toBe(0)
        ->and(quizComponents($copy))->toHaveCount(0)
        ->and($quiz->fresh()->attempts()->count())->toBe(2);
});

test('halaman quiz: duplikat pretest langsung menyarankan post test dan membuka salinannya', function () {
    [$classroom, $quiz, , $second] = pretestWithSessions();

    $component = Livewire::actingAs($classroom->teacher)->test('pages::teach.quiz-show', ['quiz' => $quiz])
        ->call('openDuplicate')
        ->assertSet('dup.type', 'posttest')
        ->assertSet('dup.title', 'Post-test: Kerjasama')
        ->set('dup.type', 'pretest')
        ->assertSet('dup.title', 'Pre-test: Kerjasama')
        ->set('dup.type', 'posttest')
        ->set('dup.learning_session_id', $second->id)
        ->set('dup.opens_at', '2026-12-09T14:00')
        ->set('dup.closes_at', '2026-12-09T13:00')
        ->call('duplicate')
        ->assertHasErrors('dup.closes_at')
        ->set('dup.closes_at', '2026-12-09T15:00')
        ->call('duplicate')
        ->assertHasNoErrors();

    $copy = Quiz::query()->whereKeyNot($quiz->id)->sole();
    $component->assertRedirect(route('teach.quizzes.show', ['quiz' => $copy, 'tab' => 'soal']));
    expect($copy->title)->toBe('Post-test: Kerjasama')->and($copy->questions()->count())->toBe(2);
    Notification::assertNothingSent(); // salinan masih draf
});

test('pindah quiz yang sudah dikerjakan: nilai ikut ke sesi baru dan jenis baru dipakai N-Gain', function () {
    [$classroom, $quiz, $first, $second] = pretestWithSessions();
    gradeQuiz($quiz, [60, 80]);
    $old = quizComponents($quiz)->sole();
    $old->update(['weight' => 35]); // bobot yang disesuaikan pengajar ikut terbawa
    expect($old->learning_session_id)->toBe($first->id);

    app(ManageQuiz::class)->relocate($quiz, $second, QuizType::Posttest, 'Post-test: Kerjasama');

    $moved = quizComponents($quiz)->sole();
    expect($moved->id)->toBe($old->id)
        ->and($moved->learning_session_id)->toBe($second->id)
        ->and($moved->name)->toBe('Quiz: Post-test: Kerjasama')
        ->and((float) $moved->weight)->toBe(35.0)
        ->and($moved->scores()->orderBy('score')->pluck('score')->all())->toBe([60.0, 80.0])
        ->and($first->components()->count())->toBe(0);

    $ngain = app(QuizAnalytics::class)->nGain($classroom);
    expect($ngain['posttest']?->id)->toBe($quiz->id)->and($ngain['pretest'])->toBeNull();
});

test('quiz dikerjakan sebelum ditautkan: menautkan lewat pengaturan membuat komponen berisi nilai', function () {
    [$classroom, $quiz, , $second] = pretestWithSessions();
    $quiz->update(['learning_session_id' => null]);
    gradeQuiz($quiz, [50, 90]);
    expect(quizComponents($quiz))->toHaveCount(0);

    Livewire::actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->call('edit', $quiz->id)
        ->set('form.learning_session_id', $second->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(quizComponents($quiz)->sole()->learning_session_id)->toBe($second->id)
        ->and(SessionScore::query()->orderBy('score')->pluck('score')->all())->toBe([50.0, 90.0]);
});

test('lepas tautan sesi menghapus komponen; kelas tidak bisa diganti setelah dikerjakan; sesi kelas lain ditolak', function () {
    [$classroom, $quiz, $first] = pretestWithSessions();
    gradeQuiz($quiz, [60, 80]);
    $manage = app(ManageQuiz::class);
    $otherSession = LearningSession::factory()->create();

    expect(fn () => $manage->relocate($quiz, $otherSession, QuizType::Pretest, $quiz->title))->toThrow(InvalidArgumentException::class);

    $data = ['classroom_id' => 0] + $quiz->only(['type', 'title', 'instructions', 'aspect', 'opens_at', 'closes_at', 'duration_minutes', 'max_attempts', 'passing_score', 'result_visibility', 'reading_display', 'score_scale']);
    expect(fn () => $manage->save($otherSession->classroom, $classroom->teacher, $data, $quiz))->toThrow(InvalidArgumentException::class, 'Kelas tidak bisa diganti');

    $manage->relocate($quiz, null, QuizType::Pretest, $quiz->title);
    expect(quizComponents($quiz))->toHaveCount(0)->and(SessionScore::count())->toBe(0)
        ->and($quiz->fresh()->attempts()->count())->toBe(2);

    // Halaman quiz menolak sesi dari kelas lain.
    Livewire::actingAs($classroom->teacher)->test('pages::teach.quiz-show', ['quiz' => $quiz])
        ->call('openRelocate')
        ->set('relocation.learning_session_id', $otherSession->id)
        ->call('relocate')
        ->assertHasErrors('relocation.learning_session_id')
        ->set('relocation.learning_session_id', $first->id)
        ->set('relocation.type', 'posttest')
        ->assertSet('relocation.title', 'Post-test: Kerjasama')
        ->call('relocate')
        ->assertHasNoErrors();

    expect($quiz->fresh()->type)->toBe(QuizType::Posttest)
        ->and(quizComponents($quiz)->sole()->scores()->count())->toBe(2);
});

test('pengajar di luar tim kelas tidak bisa menduplikat atau memindah quiz', function () {
    [, $quiz] = pretestWithSessions();

    Livewire::actingAs(teacher())->test('pages::teach.quiz-show', ['quiz' => $quiz])->assertForbidden();
});

test('komponen nilai manual dipindah ke sesi lain beserta nilainya; komponen quiz harus dipindah dari quiz-nya', function () {
    [$classroom, $quiz, $first, $second] = pretestWithSessions();
    gradeQuiz($quiz, [60, 80]);
    $manual = app(ManageComponents::class)->add($first, ['name' => 'Post-test: Mencuci Rambut', 'aspect' => 'vocabulary', 'weight' => 20, 'max_score' => 100]);
    foreach ($classroom->participants as $p) {
        SessionScore::create(['session_assessment_component_id' => $manual->id, 'user_id' => $p->id, 'score' => 100]);
    }
    $components = app(ManageComponents::class);

    expect(fn () => $components->moveToSession(quizComponents($quiz)->sole(), $second))->toThrow(InvalidArgumentException::class, 'Pindahkan dari halaman quiz')
        ->and(fn () => $components->moveToSession($manual, LearningSession::factory()->create()))->toThrow(InvalidArgumentException::class, 'kelas yang sama');

    Livewire::actingAs($classroom->teacher)->test('session.assessment-panel', ['session' => $first])
        ->call('editComponent', $manual->id)
        ->assertSee('Pindahkan ke sesi lain')
        ->set('component.name', 'Pre-test: Mencuci Rambut')
        ->set('moveTo', (string) $second->id)
        ->call('saveComponent')
        ->assertHasNoErrors()
        ->assertSet('showComponent', false);

    $manual->refresh();
    expect($manual->learning_session_id)->toBe($second->id)
        ->and($manual->name)->toBe('Pre-test: Mencuci Rambut')
        ->and($manual->scores()->count())->toBe(2);
});

test('komponen hanya bisa dipindah ke sesi yang juga dinilai pengguna itu', function () {
    [$classroom, , $first] = pretestWithSessions();
    $outsider = teacher();
    $classroom->teachers()->attach($outsider->id);
    $own = LearningSession::factory()->for($classroom)->create(['teacher_id' => $outsider->id]);
    $other = LearningSession::factory()->for($classroom)->create(['teacher_id' => $classroom->teacher_id]);
    $manual = app(ManageComponents::class)->add($own, ['name' => 'Praktik', 'aspect' => 'vocabulary', 'weight' => 20, 'max_score' => 100]);

    Livewire::actingAs($outsider)->test('session.assessment-panel', ['session' => $own])
        ->call('editComponent', $manual->id)
        ->set('moveTo', (string) $other->id)
        ->call('saveComponent')
        ->assertHasErrors('moveTo');

    expect($manual->fresh()->learning_session_id)->toBe($own->id);
});
