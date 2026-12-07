<?php

use App\Actions\Sessions\ScheduleSessions;
use App\Models\Classroom;
use App\Models\LearningSession;
use Livewire\Livewire;

/** Kelas dengan pengajar utama + tiga pengajar tim; satu sesi praktik atas nama pengajar tim pertama. */
function kelasPraktikBersama(): array
{
    $classroom = Classroom::factory()->withParticipants(1)->create();
    [$main, $co, $other] = [teacher(), teacher(), teacher()];
    $classroom->teachers()->attach([$main->id, $co->id, $other->id]);
    $session = LearningSession::factory()->for($classroom)->create(['teacher_id' => $main->id, 'topic' => 'Praktikum di Panti Lansia', 'date' => today()]);

    return compact('classroom', 'main', 'co', 'other', 'session');
}

test('admin memasang pengajar pendamping dan pendamping ikut melihat serta membuka sesi', function () {
    $k = kelasPraktikBersama();

    Livewire::actingAs(programAdmin())->test('pages::teach.sessions')
        ->call('edit', $k['session']->id)
        ->assertSee('Pengajar pendamping')
        ->set('form.co_teacher_ids', [(string) $k['co']->id, (string) $k['main']->id])
        ->call('save')
        ->assertHasNoErrors();

    // Pengajar sesi tidak dicatat ganda sebagai pendamping.
    expect($k['session']->coTeachers()->pluck('users.id')->all())->toBe([$k['co']->id]);

    Livewire::actingAs($k['co'])->test('pages::teach.sessions')
        ->assertSet('show', 'mine')
        ->assertSee('Praktikum di Panti Lansia')
        ->assertSee('Pendamping: '.$k['co']->name);

    expect($k['co']->can('view', $k['session']))->toBeTrue()
        ->and($k['co']->can('update', $k['session']))->toBeTrue()
        ->and($k['co']->can('assess', $k['session']))->toBeTrue()
        ->and($k['other']->can('view', $k['session']))->toBeFalse()
        ->and($k['other']->can('update', $k['session']))->toBeFalse();

    $this->actingAs($k['co'])->get(route('teach.sessions.show', $k['session']))->assertOk()->assertSee('Pendamping: '.$k['co']->name);
    $this->actingAs($k['other'])->get(route('teach.sessions.show', $k['session']))->assertForbidden();
});

test('pendamping di luar tim pengajar kelas ditolak', function () {
    $k = kelasPraktikBersama();
    $outsider = teacher();

    Livewire::actingAs(programAdmin())->test('pages::teach.sessions')
        ->call('edit', $k['session']->id)
        ->set('form.co_teacher_ids', [(string) $outsider->id])
        ->call('save')
        ->assertHasErrors('form.co_teacher_ids');

    expect($k['session']->coTeachers()->count())->toBe(0);
});

test('jadwal baru berulang memasang pendamping di setiap sesi', function () {
    $k = kelasPraktikBersama();

    Livewire::actingAs(programAdmin())->test('pages::teach.sessions')
        ->call('create')
        ->set('form.classroom_id', $k['classroom']->id)
        ->set('form.teacher_id', (string) $k['main']->id)
        ->set('form.co_teacher_ids', [(string) $k['co']->id, (string) $k['other']->id])
        ->set('form.date', today()->next('Monday')->toDateString())
        ->set('form.topic', 'Praktikum Lapangan')
        ->set('form.repeat', true)
        ->set('form.weekdays', [2, 3])
        ->set('form.weeks', 1)
        ->call('save')
        ->assertHasNoErrors();

    $created = LearningSession::where('topic', 'Praktikum Lapangan')->with('coTeachers')->get();
    expect($created)->toHaveCount(2)
        ->and($created->every(fn ($s) => $s->teacher_id === $k['main']->id && $s->coTeachers->pluck('id')->sort()->values()->all() === collect([$k['co']->id, $k['other']->id])->sort()->values()->all()))->toBeTrue();
});

test('pengajar tim yang mengubah sesinya tidak bisa mengubah pendamping', function () {
    $k = kelasPraktikBersama();
    app(ScheduleSessions::class)->syncCoTeachers($k['session'], [$k['co']->id]);

    Livewire::actingAs($k['main'])->test('pages::teach.sessions')
        ->call('edit', $k['session']->id)
        ->set('form.co_teacher_ids', [(string) $k['other']->id])
        ->set('form.topic', 'Praktikum di Panti Lansia (ubah)')
        ->call('save')
        ->assertHasNoErrors();

    expect($k['session']->fresh()->topic)->toBe('Praktikum di Panti Lansia (ubah)')
        ->and($k['session']->coTeachers()->pluck('users.id')->all())->toBe([$k['co']->id]);
});

test('saringan pengajar menampilkan sesi yang didampingi', function () {
    $k = kelasPraktikBersama();
    app(ScheduleSessions::class)->syncCoTeachers($k['session'], [$k['co']->id]);

    Livewire::actingAs($k['classroom']->teacher)->test('pages::teach.sessions')
        ->assertSee($k['co']->name)
        ->set('show', (string) $k['co']->id)
        ->assertSee('Praktikum di Panti Lansia');
});
