<?php

use App\Models\Classroom;
use App\Models\LearningSession;
use Livewire\Livewire;

/** Kelas dengan pengajar utama + dua pengajar tim, masing-masing punya sesi hari ini. */
function kelasDenganTimPengajar(): array
{
    $classroom = Classroom::factory()->withParticipants(1)->create();
    $co = teacher();
    $other = teacher();
    $classroom->teachers()->attach([$co->id, $other->id]);
    $make = fn (?int $teacherId, string $topic) => LearningSession::factory()->for($classroom)->create(['teacher_id' => $teacherId, 'topic' => $topic, 'date' => today()]);

    return [
        'classroom' => $classroom,
        'co' => $co,
        'other' => $other,
        'mine' => $make($co->id, 'Sesi Kosakata Co'),
        'theirs' => $make($other->id, 'Sesi Praktik Lain'),
        'lead' => $make($classroom->teacher_id, 'Sesi Pengajar Utama'),
        'none' => $make(null, 'Sesi Tanpa Pengajar'),
    ];
}

test('pengajar tim hanya melihat dan membuka sesi atas namanya', function () {
    $k = kelasDenganTimPengajar();

    Livewire::actingAs($k['co'])->test('pages::teach.sessions')
        ->assertSet('show', 'mine')
        ->assertSee('Sesi Kosakata Co')
        ->assertDontSee('Sesi Praktik Lain')
        ->assertDontSee('Sesi Pengajar Utama')
        ->assertDontSee('Sesi Tanpa Pengajar')
        ->assertDontSee('Semua pengajar')
        // Mengubah saringan lewat URL tetap dikunci ke sesi sendiri.
        ->set('show', 'all')
        ->assertSet('show', 'mine')
        ->assertDontSee('Sesi Praktik Lain');

    expect($k['co']->can('view', $k['mine']))->toBeTrue()
        ->and($k['co']->can('view', $k['theirs']))->toBeFalse()
        ->and($k['co']->can('update', $k['lead']))->toBeFalse();

    $this->actingAs($k['co'])->get(route('teach.sessions.show', $k['theirs']))->assertForbidden();
});

test('pengajar utama melihat semua sesi kelas beserta nama pengajarnya', function () {
    $k = kelasDenganTimPengajar();
    $lead = $k['classroom']->teacher;

    Livewire::actingAs($lead)->test('pages::teach.sessions')
        ->assertSet('show', 'all')
        ->assertSee(['Sesi Kosakata Co', 'Sesi Praktik Lain', 'Sesi Pengajar Utama', 'Sesi Tanpa Pengajar'])
        ->assertSee([$k['co']->name, $k['other']->name, 'Pengajar belum ditentukan'])
        ->set('show', 'mine')
        ->assertSee(['Sesi Pengajar Utama', 'Sesi Tanpa Pengajar'])
        ->assertDontSee('Sesi Praktik Lain')
        ->set('show', (string) $k['other']->id)
        ->assertSee('Sesi Praktik Lain')
        ->assertDontSee('Sesi Kosakata Co');

    expect($lead->can('update', $k['theirs']))->toBeTrue();
});

test('admin menetapkan pengajar sesi dan pengajar di luar kelas ditolak', function () {
    $k = kelasDenganTimPengajar();
    $outsider = teacher();

    Livewire::actingAs(programAdmin())->test('pages::teach.sessions')
        ->call('edit', $k['none']->id)
        ->set('form.teacher_id', (string) $outsider->id)
        ->call('save')
        ->assertHasErrors('form.teacher_id')
        ->set('form.teacher_id', (string) $k['co']->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($k['none']->fresh()->teacher_id)->toBe($k['co']->id);
});

test('pengajar tim menjadwalkan sesi atas namanya sendiri', function () {
    $k = kelasDenganTimPengajar();

    Livewire::actingAs($k['co'])->test('pages::teach.sessions')
        ->call('create')
        ->set('form.classroom_id', $k['classroom']->id)
        ->set('form.topic', 'Latihan Mandiri')
        ->set('form.teacher_id', (string) $k['other']->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(LearningSession::where('topic', 'Latihan Mandiri')->value('teacher_id'))->toBe($k['co']->id);
});

test('peserta melihat nama pengajar di sesi hari ini', function () {
    $k = kelasDenganTimPengajar();

    Livewire::actingAs($k['classroom']->participants->first())->test('pages::participant.session-code')
        ->assertSee(['Sesi Kosakata Co', $k['co']->name]);
});
