<?php

use App\Actions\Sessions\ManagePublicCheckin;
use App\Actions\Sessions\RecordPublicCheckin;
use App\Enums\AttendanceStatus;
use App\Enums\CheckinAttendeeType;
use App\Models\Classroom;
use App\Models\LearningSession;
use App\Models\SessionAttendance;
use App\Models\SessionCheckin;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/** Sesi acara dengan absen QR yang sedang dibuka. */
function openCheckinSession(int $participants = 2): LearningSession
{
    $classroom = Classroom::factory()->withParticipants($participants)->create();
    $session = LearningSession::factory()->for($classroom)->create(['teacher_id' => $classroom->teacher_id, 'date' => today(), 'topic' => 'Penutupan']);

    return app(ManagePublicCheckin::class)->open($session, now()->subHour(), now()->addHours(3))->fresh();
}

beforeEach(fn () => RateLimiter::clear('public-checkin:127.0.0.1'));

test('halaman absen QR bisa dibuka tanpa login', function () {
    $session = openCheckinSession();

    $this->get(route('checkin.public', $session->public_checkin_token))
        ->assertOk()->assertSee('Absen kehadiran')->assertSee('Penutupan')->assertSee('No. HP');
});

test('token yang salah memberi 404', function () {
    openCheckinSession();

    $this->get('/hadir/'.str_repeat('a', 32))->assertNotFound();
});

test('peserta dikenali dari No. HP dan tercatat hadir di sesi', function () {
    $session = openCheckinSession();
    $participant = $session->classroom->participants->first();
    $participant->update(['phone' => '6281234500001']);

    Livewire::test('pages::public.checkin', ['token' => $session->public_checkin_token])
        ->set('phone', '0812-3450-0001')
        ->call('check')
        ->assertHasNoErrors()
        ->assertSet('needsGuestDetails', false)
        ->assertSee('Kehadiran tercatat');

    $checkin = SessionCheckin::sole();
    expect($checkin->user_id)->toBe($participant->id)
        ->and($checkin->attendee_type)->toBe(CheckinAttendeeType::Participant)
        ->and($checkin->phone)->toBe('6281234500001');

    $attendance = SessionAttendance::query()->where('learning_session_id', $session->id)->where('user_id', $participant->id)->sole();
    expect($attendance->status)->toBe(AttendanceStatus::Present);
});

test('pengajar dikenali dari No. HP tanpa mengisi data tamu', function () {
    $session = openCheckinSession();
    $session->teacher->update(['phone' => '6281234500002']);

    Livewire::test('pages::public.checkin', ['token' => $session->public_checkin_token])
        ->set('phone', '081234500002')->call('check')->assertSee('Kehadiran tercatat');

    expect(SessionCheckin::sole()->attendee_type)->toBe(CheckinAttendeeType::Teacher)
        ->and(SessionAttendance::count())->toBe(0);
});

test('nomor tidak terdaftar diminta nama dan instansi, lalu tercatat sebagai tamu', function () {
    $session = openCheckinSession();

    $page = Livewire::test('pages::public.checkin', ['token' => $session->public_checkin_token])
        ->set('phone', '085299990000')->call('check')
        ->assertSet('needsGuestDetails', true)
        ->assertSee('Nomor ini belum terdaftar');

    $page->call('submit')->assertHasErrors(['name', 'institution']);

    $page->set('name', 'Ibu Kepala Dinas')->set('institution', 'Dinas Kesehatan Sulut')->call('submit')
        ->assertHasNoErrors()->assertSee('Terima kasih, Ibu Kepala Dinas.');

    $checkin = SessionCheckin::sole();
    expect($checkin->attendee_type)->toBe(CheckinAttendeeType::Guest)
        ->and($checkin->user_id)->toBeNull()
        ->and($checkin->institution)->toBe('Dinas Kesehatan Sulut')
        ->and($checkin->phone)->toBe('6285299990000');
});

test('satu No. HP hanya tercatat sekali', function () {
    $session = openCheckinSession();
    $action = app(RecordPublicCheckin::class);

    $first = $action->handle($session, ['phone' => '085211112222', 'name' => 'Tamu A', 'institution' => 'Mitra']);
    $second = $action->handle($session, ['phone' => '+62 852-1111-2222', 'name' => 'Tamu B', 'institution' => 'Lain']);

    expect($first['created'])->toBeTrue()
        ->and($second['created'])->toBeFalse()
        ->and($second['checkin']->name)->toBe('Tamu A')
        ->and(SessionCheckin::count())->toBe(1);

    Livewire::test('pages::public.checkin', ['token' => $session->public_checkin_token])
        ->set('phone', '085211112222')->call('check')->assertSee('Sudah tercatat hadir');
});

test('absen ditolak di luar jam buka meskipun dikirim langsung ke server', function () {
    $session = openCheckinSession();
    $session->forceFill(['public_checkin_opens_at' => now()->addHour(), 'public_checkin_closes_at' => now()->addHours(2)])->save();

    expect(fn () => app(RecordPublicCheckin::class)->handle($session, ['phone' => '085200000001', 'name' => 'Tamu', 'institution' => 'X']))
        ->toThrow(InvalidArgumentException::class, 'Absen dibuka');

    app(ManagePublicCheckin::class)->close($session->fresh());

    expect(fn () => app(RecordPublicCheckin::class)->handle($session->fresh(), ['phone' => '085200000001', 'name' => 'Tamu', 'institution' => 'X']))
        ->toThrow(InvalidArgumentException::class, 'sudah ditutup');

    $this->get(route('checkin.public', $session->public_checkin_token))->assertOk()->assertSee('Absen sudah ditutup');
    expect(SessionCheckin::count())->toBe(0);
});

test('nomor HP yang tidak valid ditolak', function () {
    $session = openCheckinSession();

    Livewire::test('pages::public.checkin', ['token' => $session->public_checkin_token])
        ->set('phone', '12345')->call('check')->assertHasErrors('phone');

    expect(SessionCheckin::count())->toBe(0);
});

test('pengelola sesi membuka absen QR, melihat daftar hadir, dan mengunduh Excel', function () {
    $classroom = Classroom::factory()->withParticipants(1)->create();
    $session = LearningSession::factory()->for($classroom)->create(['teacher_id' => $classroom->teacher_id, 'date' => today()]);
    $admin = programAdmin();

    Livewire::actingAs($admin)->test('session.public-checkin-panel', ['session' => $session])
        ->assertSee('Buka absen QR')
        ->call('openSettings')
        ->assertSet('opens_at', today()->setTime(6, 0)->format('Y-m-d\TH:i'))
        ->assertSet('closes_at', today()->setTime(23, 59)->format('Y-m-d\TH:i'))
        ->call('save')
        ->assertHasNoErrors();

    $session->refresh();
    expect($session->public_checkin_token)->toHaveLength(32);

    SessionCheckin::factory()->for($session, 'session')->create(['name' => 'Bapak Tamu Undangan']);

    Livewire::actingAs($admin)->test('session.public-checkin-panel', ['session' => $session])
        ->assertSee('Bapak Tamu Undangan')->assertSee(route('checkin.public', $session->public_checkin_token));

    $this->actingAs($admin)->get(route('teach.sessions.checkins-excel', $session))->assertOk()->assertDownload();
    $this->actingAs($admin)->get(route('teach.sessions.checkin-poster', $session))->assertOk()->assertSee('Scan untuk absen');
});

test('jam tutup harus sesudah jam buka', function () {
    $session = openCheckinSession();

    Livewire::actingAs(programAdmin())->test('session.public-checkin-panel', ['session' => $session])
        ->set('opens_at', now()->format('Y-m-d\TH:i'))
        ->set('closes_at', now()->subHour()->format('Y-m-d\TH:i'))
        ->call('save')
        ->assertHasErrors('closes_at');
});

test('peserta dan pengajar kelas lain tidak bisa membuka daftar hadir QR', function () {
    $session = openCheckinSession();

    $this->actingAs(participant())->get(route('teach.sessions.checkins-excel', $session))->assertForbidden();
    $this->actingAs(teacher())->get(route('teach.sessions.checkin-poster', $session))->assertForbidden();

    Livewire::actingAs(teacher())->test('session.public-checkin-panel', ['session' => $session])->assertForbidden();
});

test('pimpinan hanya bisa melihat, tidak bisa membuka atau menutup absen QR', function () {
    $session = openCheckinSession();

    Livewire::actingAs(leader())->test('session.public-checkin-panel', ['session' => $session])
        ->assertOk()->assertDontSee('Tutup sekarang')
        ->call('close')->assertForbidden();

    expect($session->fresh()->publicCheckinIsOpen())->toBeTrue();
});
