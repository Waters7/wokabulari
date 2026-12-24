<?php

use App\Actions\Sessions\ManagePublicCheckin;
use App\Actions\Sessions\RecordPublicCheckin;
use App\Enums\AttendanceStatus;
use App\Enums\CheckinAttendeeType;
use App\Enums\CheckinMode;
use App\Exports\SessionCheckinsExport;
use App\Models\Classroom;
use App\Models\LearningSession;
use App\Models\SessionAttendance;
use App\Models\SessionCheckin;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** Sesi acara dengan absen QR yang sedang dibuka. */
function openCheckinSession(int $participants = 2): LearningSession
{
    $classroom = Classroom::factory()->withParticipants($participants)->create();
    $session = LearningSession::factory()->for($classroom)->create(['teacher_id' => $classroom->teacher_id, 'date' => today(), 'topic' => 'Penutupan']);

    return app(ManagePublicCheckin::class)->open($session, now()->subHour(), now()->addHours(3))->fresh();
}

/** @return array{phone: string, name: string, institution: string, position: string, attendance_mode: string} */
function checkinData(string $phone, array $overrides = []): array
{
    return $overrides + ['phone' => $phone, 'name' => 'Ibu Kepala Dinas', 'institution' => 'Dinas Kesehatan Sulut', 'position' => 'Kepala Seksi', 'attendance_mode' => 'onsite'];
}

beforeEach(fn () => RateLimiter::clear('public-checkin:127.0.0.1'));

test('halaman absen QR bisa dibuka tanpa login dan meminta nama, instansi, jabatan, cara hadir, No. HP', function () {
    $session = openCheckinSession();

    $this->get(route('checkin.public', $session->public_checkin_token))
        ->assertOk()->assertSee('Absen kehadiran')->assertSee('Penutupan')
        ->assertSee('Nama lengkap')->assertSee('Instansi')->assertSee('Jabatan')
        ->assertSee('Onsite')->assertSee('Online')->assertSee('No. HP');
});

test('token yang salah memberi 404', function () {
    openCheckinSession();

    $this->get('/hadir/'.str_repeat('a', 32))->assertNotFound();
});

test('semua kolom wajib diisi', function () {
    $session = openCheckinSession();

    Livewire::test('pages::public.checkin', ['token' => $session->public_checkin_token])
        ->call('submit')
        ->assertHasErrors(['name', 'institution', 'position', 'attendance_mode', 'phone']);

    Livewire::test('pages::public.checkin', ['token' => $session->public_checkin_token])
        ->set('name', 'Tamu')->set('institution', 'Mitra')->set('position', 'Staf')->set('phone', '081234567890')
        ->set('attendance_mode', 'hybrid')
        ->call('submit')->assertHasErrors('attendance_mode');

    expect(SessionCheckin::count())->toBe(0);
});

test('peserta dikenali dari No. HP, tercatat hadir di sesi, dan data yang diketik ikut tersimpan', function () {
    $session = openCheckinSession();
    $participant = $session->classroom->participants->first();
    $participant->update(['phone' => '6281234500001']);

    Livewire::test('pages::public.checkin', ['token' => $session->public_checkin_token])
        ->set('name', 'Angel Lumowa')->set('institution', 'SMK Negeri 1 Manado')->set('position', 'Peserta')
        ->set('attendance_mode', 'online')->set('phone', '0812-3450-0001')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSee('Kehadiran tercatat')->assertSee('Terima kasih, Angel Lumowa.');

    $checkin = SessionCheckin::sole();
    expect($checkin->user_id)->toBe($participant->id)
        ->and($checkin->attendee_type)->toBe(CheckinAttendeeType::Participant)
        ->and($checkin->attendance_mode)->toBe(CheckinMode::Online)
        ->and($checkin->position)->toBe('Peserta')
        ->and($checkin->institution)->toBe('SMK Negeri 1 Manado')
        ->and($checkin->phone)->toBe('6281234500001');

    $attendance = SessionAttendance::query()->where('learning_session_id', $session->id)->where('user_id', $participant->id)->sole();
    expect($attendance->status)->toBe(AttendanceStatus::Present);
});

test('pengajar dikenali dari No. HP', function () {
    $session = openCheckinSession();
    $session->teacher->update(['phone' => '6281234500002']);

    app(RecordPublicCheckin::class)->handle($session, checkinData('081234500002', ['position' => 'Pengajar Bahasa Inggris']));

    expect(SessionCheckin::sole()->attendee_type)->toBe(CheckinAttendeeType::Teacher)
        ->and(SessionAttendance::count())->toBe(0);
});

test('nomor tidak terdaftar tercatat sebagai tamu', function () {
    $session = openCheckinSession();

    Livewire::test('pages::public.checkin', ['token' => $session->public_checkin_token])
        ->set('name', 'Ibu Kepala Dinas')->set('institution', 'Dinas Kesehatan Sulut')->set('position', 'Kepala Seksi')
        ->set('attendance_mode', 'onsite')->set('phone', '085299990000')
        ->call('submit')
        ->assertHasNoErrors()->assertSee('Terima kasih, Ibu Kepala Dinas.');

    $checkin = SessionCheckin::sole();
    expect($checkin->attendee_type)->toBe(CheckinAttendeeType::Guest)
        ->and($checkin->user_id)->toBeNull()
        ->and($checkin->attendance_mode)->toBe(CheckinMode::Onsite)
        ->and($checkin->phone)->toBe('6285299990000');
});

test('satu No. HP hanya tercatat sekali dan nama pencatat sebelumnya tidak ditampilkan', function () {
    $session = openCheckinSession();
    $action = app(RecordPublicCheckin::class);

    $first = $action->handle($session, checkinData('085211112222', ['name' => 'Tamu Pertama']));
    $second = $action->handle($session, checkinData('+62 852-1111-2222', ['name' => 'Tamu Kedua']));

    expect($first['created'])->toBeTrue()
        ->and($second['created'])->toBeFalse()
        ->and($second['checkin']->name)->toBe('Tamu Pertama')
        ->and(SessionCheckin::count())->toBe(1);

    Livewire::test('pages::public.checkin', ['token' => $session->public_checkin_token])
        ->set('name', 'Orang Lain')->set('institution', 'Mitra')->set('position', 'Staf')
        ->set('attendance_mode', 'online')->set('phone', '085211112222')
        ->call('submit')
        ->assertSee('Sudah tercatat hadir')->assertDontSee('Tamu Pertama');
});

test('absen ditolak di luar jam buka meskipun dikirim langsung ke server', function () {
    $session = openCheckinSession();
    $session->forceFill(['public_checkin_opens_at' => now()->addHour(), 'public_checkin_closes_at' => now()->addHours(2)])->save();

    expect(fn () => app(RecordPublicCheckin::class)->handle($session, checkinData('085200000001')))
        ->toThrow(InvalidArgumentException::class, 'Absen dibuka');

    app(ManagePublicCheckin::class)->close($session->fresh());

    expect(fn () => app(RecordPublicCheckin::class)->handle($session->fresh(), checkinData('085200000001')))
        ->toThrow(InvalidArgumentException::class, 'sudah ditutup');

    $this->get(route('checkin.public', $session->public_checkin_token))->assertOk()->assertSee('Absen sudah ditutup');
    expect(SessionCheckin::count())->toBe(0);
});

test('nomor HP yang tidak valid ditolak', function () {
    $session = openCheckinSession();

    expect(fn () => app(RecordPublicCheckin::class)->handle($session, checkinData('628')))
        ->toThrow(InvalidArgumentException::class, 'Nomor HP tidak valid');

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

    SessionCheckin::factory()->for($session, 'session')->create(['name' => 'Bapak Tamu Undangan', 'position' => 'Kepala Dinas', 'attendance_mode' => CheckinMode::Online]);

    Livewire::actingAs($admin)->test('session.public-checkin-panel', ['session' => $session])
        ->assertSee('Bapak Tamu Undangan')->assertSee('Kepala Dinas')->assertSee('Online: 1')
        ->assertSee(route('checkin.public', $session->public_checkin_token));

    $rows = (new SessionCheckinsExport($session))->collection();
    expect((new SessionCheckinsExport($session))->headings())->toContain('Jabatan', 'Cara hadir')
        ->and($rows->first())->toContain('Bapak Tamu Undangan', 'Kepala Dinas', 'Online');

    $this->actingAs($admin)->get(route('teach.sessions.checkins-excel', $session))->assertOk()->assertDownload();
    $this->actingAs($admin)->get(route('teach.sessions.checkin-poster', $session))->assertOk()->assertSee('Scan untuk absen')->assertSee('jabatan');
});

test('isian tamu tidak pernah menjadi rumus di Excel daftar hadir', function () {
    $session = openCheckinSession();
    SessionCheckin::factory()->for($session, 'session')->create(['name' => '=HYPERLINK("http://contoh.id","klik")']);

    $path = tempnam(sys_get_temp_dir(), 'wk').'.xlsx';
    file_put_contents($path, Excel::raw(new SessionCheckinsExport($session), Maatwebsite\Excel\Excel::XLSX));
    $cell = IOFactory::load($path)->getActiveSheet()->getCell('C2');
    unlink($path);

    expect($cell->getDataType())->toBe(DataType::TYPE_STRING)->and($cell->getValue())->toStartWith('=HYPERLINK');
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
