<?php

use App\Actions\Evaluations\SubmitEvaluation;
use App\Models\Batch;
use App\Models\Classroom;
use App\Models\EvaluationQuestion;
use App\Models\EvaluationResponse;
use App\Models\ProgramEvaluation;
use App\Notifications\EvaluationAssignedNotification;
use App\Services\Evaluations\EvaluationCompletion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/** Survei anonim untuk peserta (3) dan pengajar kelas; satu peserta sudah mengisi. */
function completionSurvey(): array
{
    $classroom = Classroom::factory()->withParticipants(3)->create(['batch_id' => Batch::factory()->create(['is_active' => true])->id]);
    $evaluation = ProgramEvaluation::factory()->published()->forBatch($classroom->batch)->create(['target_teachers' => true, 'is_anonymous' => true]);
    $question = EvaluationQuestion::factory()->for($evaluation, 'evaluation')->create(['sort_order' => 1]);
    $filled = $classroom->participants->sortBy('name')->first();
    app(SubmitEvaluation::class)->handle($evaluation->fresh('questions'), $filled, [$question->id => 5]);

    return [$classroom, $evaluation->fresh(), $filled];
}

test('daftar pengisian menandai siapa yang sudah dan belum mengisi tanpa membuka anonimitas', function () {
    [$classroom, $evaluation, $filled] = completionSurvey();

    expect(EvaluationResponse::query()->sole()->user_id)->toBeNull();

    $rows = app(EvaluationCompletion::class)->rows($evaluation);
    expect($rows)->toHaveCount(4)
        ->and($rows->firstWhere('user.id', $filled->id)['responded'])->toBeTrue()
        ->and($rows->where('responded', false)->pluck('user.id')->all())->not->toContain($filled->id)
        ->and($rows->firstWhere('user.id', $classroom->teacher_id)['role'])->toBe('teacher');
});

test('halaman pengisian menampilkan yang belum mengisi secara bawaan', function () {
    [$classroom, $evaluation, $filled] = completionSurvey();
    $pending = $classroom->participants->firstWhere('id', '!=', $filled->id);

    Livewire::actingAs(programAdmin())->test('pages::manage.evaluation-completion', ['evaluation' => $evaluation])
        ->assertSee('1')->assertSee('/4')
        ->assertSee($pending->name)
        ->assertDontSee($filled->name)
        ->set('status', 'sudah')
        ->assertSee($filled->name)
        ->assertDontSee($pending->name)
        ->set('status', 'semua')
        ->set('role', 'teacher')
        ->assertSee($classroom->teacher->name)
        ->assertDontSee($filled->name);

    $this->actingAs(programAdmin())->get(route('manage.evaluations.show', $evaluation))->assertSee('Lihat siapa yang belum mengisi');
});

test('pengingat manual hanya ke yang belum mengisi dan dibatasi sekali per jam', function () {
    Notification::fake();
    Cache::flush();
    [$classroom, $evaluation, $filled] = completionSurvey();

    $page = Livewire::actingAs(programAdmin())->test('pages::manage.evaluation-completion', ['evaluation' => $evaluation])->call('remind');

    Notification::assertSentTo($classroom->participants->where('id', '!=', $filled->id), EvaluationAssignedNotification::class);
    Notification::assertSentTo($classroom->teacher, EvaluationAssignedNotification::class);
    Notification::assertNotSentTo($filled, EvaluationAssignedNotification::class);
    Notification::assertCount(3);

    $page->call('remind');
    Notification::assertCount(3);
});

test('pimpinan bisa melihat pengisian tetapi tidak bisa mengirim pengingat', function () {
    Notification::fake();
    [, $evaluation] = completionSurvey();

    Livewire::actingAs(leader())->test('pages::manage.evaluation-completion', ['evaluation' => $evaluation])
        ->assertOk()->assertDontSee('Ingatkan yang belum')
        ->call('remind')->assertForbidden();

    Notification::assertNothingSent();
});

test('peserta dan pengajar tidak bisa membuka halaman pengisian', function () {
    [$classroom, $evaluation] = completionSurvey();

    $this->actingAs($classroom->participants->first())->get(route('manage.evaluations.completion', $evaluation))->assertForbidden();
    $this->actingAs($classroom->teacher)->get(route('manage.evaluations.completion', $evaluation))->assertForbidden();
});

test('pengingat ditolak bila survei sudah selesai', function () {
    [, $evaluation] = completionSurvey();
    $evaluation->update(['closes_at' => now()->subMinute()]);

    Livewire::actingAs(programAdmin())->test('pages::manage.evaluation-completion', ['evaluation' => $evaluation])
        ->assertDontSee('Ingatkan yang belum')
        ->call('remind')->assertForbidden();
});
