<?php

use App\Http\Requests\ParticipantPasswordRequest;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    config(['wokabulari.participant_default_password' => 'sandi-awal']);
});

test('admin mengatur kata sandi baru peserta tanpa wajib ganti, lalu peserta bisa login', function () {
    $participant = participant();
    $participant->forceFill(['must_change_password' => true])->save();

    Livewire::actingAs(programAdmin())->test('pages::master.participants')
        ->call('openPassword', $participant->id)
        ->assertSet('passwordTargets', [$participant->id])
        ->assertSee('Atur kata sandi '.$participant->name)
        ->set('passwordMode', 'custom')
        ->set('newPassword', 'Manado2026')
        ->set('passwordMustChange', false)
        ->call('applyPassword')
        ->assertHasNoErrors()
        ->assertSet('showPassword', false)
        ->assertSet('newPassword', '');

    $participant->refresh();
    expect(Hash::check('Manado2026', $participant->password))->toBeTrue()
        ->and($participant->must_change_password)->toBeFalse();

    // Log aktivitas mencatat siapa yang diubah, tanpa kata sandinya.
    $log = Activity::query()->where('description', 'Mengatur kata sandi baru untuk peserta')->sole();
    expect($log->subject_id)->toBe($participant->id)
        ->and(json_encode($log->properties))->not->toContain('Manado2026');

    auth()->guard('web')->logout();
    $this->post(route('login.store'), ['login' => $participant->email, 'password' => 'Manado2026']);
    $this->assertAuthenticatedAs($participant);
});

test('kata sandi baru bisa diwajibkan ganti saat login berikutnya', function () {
    $participant = participant();

    Livewire::actingAs(programAdmin())->test('pages::master.participants')
        ->call('openPassword', $participant->id)
        ->set('passwordMode', 'custom')
        ->set('newPassword', 'Sementara123')
        ->call('applyPassword')
        ->assertHasNoErrors();

    $participant->refresh();
    expect(Hash::check('Sementara123', $participant->password))->toBeTrue()
        ->and($participant->must_change_password)->toBeTrue();
});

test('sandi awal selalu wajib diganti walau centang wajib ganti dimatikan', function () {
    $participant = participant();

    Livewire::actingAs(programAdmin())->test('pages::master.participants')
        ->call('openPassword', $participant->id)
        ->set('passwordMustChange', false)
        ->call('applyPassword')
        ->assertHasNoErrors();

    $participant->refresh();
    expect(Hash::check('sandi-awal', $participant->password))->toBeTrue()
        ->and($participant->must_change_password)->toBeTrue();
});

test('kata sandi baru massal untuk peserta terpilih; akun bukan peserta tidak ikut berubah', function () {
    $users = collect(range(1, 3))->map(fn () => participant());
    $teacher = teacher();
    $teacherHash = $teacher->password;
    $untouched = participant();

    Livewire::actingAs(programAdmin())->test('pages::master.participants')
        ->set('selected', [...$users->pluck('id')->all(), $teacher->id])
        ->call('openPassword')
        ->assertSee('Atur kata sandi 4 peserta')
        ->set('passwordMode', 'custom')
        ->set('newPassword', 'Kelas2026')
        ->set('passwordMustChange', false)
        ->call('applyPassword')
        ->assertHasNoErrors()
        ->assertSet('selected', []);

    $users->each(fn ($user) => expect(Hash::check('Kelas2026', $user->fresh()->password))->toBeTrue());
    expect($teacher->fresh()->password)->toBe($teacherHash)
        ->and(Hash::check('Kelas2026', $untouched->fresh()->password))->toBeFalse();
});

test('atur satu peserta lewat menu baris tidak menghapus pilihan massal', function () {
    [$a, $b] = [participant(), participant()];

    Livewire::actingAs(programAdmin())->test('pages::master.participants')
        ->set('selected', [$a->id, $b->id])
        ->call('openPassword', $a->id)
        ->call('applyPassword')
        ->assertSet('selected', [$a->id, $b->id]);
});

test('kata sandi baru wajib diisi dan memenuhi aturan', function () {
    $participant = participant();
    $hash = $participant->password;

    $page = Livewire::actingAs(programAdmin())->test('pages::master.participants')
        ->call('openPassword', $participant->id)
        ->set('passwordMode', 'custom')
        ->call('applyPassword')
        ->assertHasErrors(['password' => 'Isi kata sandi baru.'])
        ->assertSet('showPassword', true);

    $page->set('newPassword', 'abc')
        ->call('applyPassword')
        ->assertHasErrors('password');

    expect($participant->fresh()->password)->toBe($hash);
});

test('hanya pengelola peserta yang bisa mengatur kata sandi', function () {
    $participant = participant();

    Livewire::actingAs(teacher())->test('pages::master.participants')
        ->call('openPassword', $participant->id)
        ->assertForbidden();

    Livewire::actingAs(teacher())->test('pages::master.participants')
        ->set('passwordTargets', [$participant->id])
        ->set('passwordMode', 'custom')
        ->set('newPassword', 'Manado2026')
        ->call('applyPassword')
        ->assertForbidden();

    expect(Hash::check('Manado2026', $participant->fresh()->password))->toBeFalse()
        ->and((new ParticipantPasswordRequest)->setUserResolver(fn () => teacher())->authorize())->toBeFalse()
        ->and((new ParticipantPasswordRequest)->setUserResolver(fn () => programAdmin())->authorize())->toBeTrue();
});
