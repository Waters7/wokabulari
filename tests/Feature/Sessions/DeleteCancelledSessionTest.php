<?php

use App\Actions\Sessions\DeleteCancelledSession;
use App\Enums\SessionStatus;
use App\Models\Classroom;
use App\Models\LearningSession;
use App\Models\Quiz;
use App\Models\SessionMaterial;
use Livewire\Livewire;

beforeEach(function () {
    $this->classroom = Classroom::factory()->create();
    $this->session = LearningSession::factory()->for($this->classroom)->create(['status' => SessionStatus::Cancelled]);
});

test('pengajar menghapus sesi yang dibatalkan dari halaman jadwal', function () {
    Livewire::actingAs($this->classroom->teacher)->test('pages::teach.sessions', ['week' => $this->session->date->toDateString()])
        ->assertSee('Hapus sesi')
        ->call('destroy', $this->session->id)
        ->assertHasNoErrors();

    expect(LearningSession::find($this->session->id))->toBeNull()
        ->and(LearningSession::withTrashed()->find($this->session->id)->trashed())->toBeTrue();
});

test('sesi terjadwal tidak bisa dihapus, harus dibatalkan dulu', function () {
    $scheduled = LearningSession::factory()->for($this->classroom)->create();

    expect($this->classroom->teacher->can('delete', $scheduled))->toBeFalse()
        ->and($this->classroom->teacher->can('delete', $this->session))->toBeTrue();

    Livewire::actingAs($this->classroom->teacher)->test('pages::teach.sessions')
        ->call('destroy', $scheduled->id)
        ->assertForbidden();

    expect($scheduled->fresh())->not->toBeNull();
});

test('sesi batal yang masih berisi materi atau quiz tidak dihapus', function () {
    SessionMaterial::factory()->create(['learning_session_id' => $this->session->id]);
    Quiz::factory()->for($this->classroom)->create(['learning_session_id' => $this->session->id]);

    expect(fn () => app(DeleteCancelledSession::class)->handle($this->session))
        ->toThrow(InvalidArgumentException::class, 'materi, quiz');

    Livewire::actingAs($this->classroom->teacher)->test('pages::teach.sessions')
        ->call('destroy', $this->session->id);

    expect($this->session->fresh())->not->toBeNull();
});

test('pimpinan dan pengajar lain tidak bisa menghapus sesi', function () {
    expect(leader()->can('delete', $this->session))->toBeFalse()
        ->and(teacher()->can('delete', $this->session))->toBeFalse()
        ->and(programAdmin()->can('delete', $this->session))->toBeTrue();
});
