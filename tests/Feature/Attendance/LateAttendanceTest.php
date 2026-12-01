<?php

use App\Actions\Attendance\ReviewLateAttendance;
use App\Actions\Attendance\SubmitLateAttendance;
use App\Enums\AttendanceStatus;
use App\Enums\ReviewStatus;
use App\Events\DailyAttendanceRecorded;
use App\Models\Batch;
use App\Models\Classroom;
use App\Models\DailyAttendance;
use App\Models\LateAttendanceRequest;
use App\Models\Location;
use App\Models\User;
use App\Notifications\LateAttendanceRequested;
use App\Notifications\LateAttendanceReviewed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Rabu 28 Okt 2026. Absen Senin–Jumat 05.00, tepat waktu s.d. 07.30, ditutup 09.00.
 * Kampus 1.4605, 124.8228 radius 150 m.
 */
function lateSetup(): array
{
    config(['wokabulari.face_verification_enabled' => true, 'wokabulari.geofence_enabled' => true]);
    Storage::fake('private');

    $batch = Batch::factory()->create(['start_date' => '2026-10-01', 'end_date' => '2026-12-31', 'attendance_days' => [1, 2, 3, 4, 5],
        'attendance_opens_at' => '05:00', 'attendance_late_after' => '07:30', 'attendance_closes_at' => '09:00']);
    $location = Location::factory()->create(['latitude' => 1.4605, 'longitude' => 124.8228, 'radius_m' => 150]);
    $classroom = Classroom::factory()->for($batch)->create(['location_id' => $location->id]);
    $user = User::factory()->participant()->create(['name' => 'Angel Lumowa']);
    $user->profile->update(['face_descriptor' => array_fill(0, 128, 0.1), 'face_enrolled_at' => now()]);
    $classroom->participants()->attach($user->id, ['joined_at' => now()]);

    return [$user->fresh(), $classroom];
}

function latePayload(array $overrides = []): array
{
    return array_merge([
        'descriptor' => array_fill(0, 128, 0.1),
        'selfie' => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/brand/icon-96.png'))),
        'latitude' => 1.4606,
        'longitude' => 124.8229,
        'accuracy' => 15,
    ], $overrides);
}

function lateAt(string $time): void
{
    Carbon::setTestNow(Carbon::parse("2026-10-28 {$time}", 'Asia/Makassar'));
}

afterEach(fn () => Carbon::setTestNow());

test('hari ini hanya bisa diajukan setelah absen ditutup; hari absen s.d. 2 hari ke belakang', function () {
    [$user] = lateSetup();
    $late = app(SubmitLateAttendance::class);
    $dates = fn () => collect($late->eligibleDates($user))->map->toDateString()->all();

    lateAt('08:00');
    expect($dates())->toBe(['2026-10-27', '2026-10-26']);
    expect(fn () => $late->handle($user, '2026-10-28', 'Ban motor bocor di jalan', latePayload()))->toThrow(InvalidArgumentException::class, 'masih dibuka');

    lateAt('10:00');
    expect($dates())->toBe(['2026-10-28', '2026-10-27', '2026-10-26']);
    expect(fn () => $late->handle($user, '2026-10-25', 'Lupa absen hari Minggu', latePayload()))->toThrow(InvalidArgumentException::class, 's.d. 2 hari');
    expect(fn () => $late->handle($user, '2026-10-29', 'Besok terlambat', latePayload()))->toThrow(InvalidArgumentException::class, 'belum lewat');

    // Senin 2 Nov: Sabtu-Minggu bukan hari absen, jadi hanya Senin (setelah tutup) yang tersisa.
    Carbon::setTestNow(Carbon::parse('2026-11-02 10:00', 'Asia/Makassar'));
    expect($dates())->toBe(['2026-11-02']);
});

test('wajah & lokasi tidak cocok tetap diterima sebagai peringatan; pengajar kelas & admin program diberi tahu', function () {
    Notification::fake();
    [$user, $classroom] = lateSetup();
    $admin = programAdmin();
    $otherTeacher = teacher();
    lateAt('10:15');

    $request = app(SubmitLateAttendance::class)->handle($user, '2026-10-28', '  Ban motor bocor di jalan menuju kampus.  ',
        latePayload(['latitude' => 1.4705, 'longitude' => 124.8328, 'descriptor' => array_fill(0, 128, -0.1)]));

    expect($request->status)->toBe(ReviewStatus::Pending)
        ->and($request->reason)->toBe('Ban motor bocor di jalan menuju kampus.')
        ->and($request->warnings)->toHaveCount(2)
        ->and($request->warnings[0])->toContain('radius')
        ->and($request->warnings[1])->toContain('Wajah tidak cocok');
    Storage::disk('private')->assertExists($request->selfie_path);

    Notification::assertSentTo($classroom->teacher, LateAttendanceRequested::class);
    Notification::assertSentTo($admin, LateAttendanceRequested::class);
    Notification::assertNotSentTo($otherTeacher, LateAttendanceRequested::class);
    Notification::assertNotSentTo($user, LateAttendanceRequested::class);
});

test('satu pengajuan per tanggal, alasan wajib, dan tidak bisa bila sudah Hadir/Izin', function () {
    Notification::fake();
    [$user] = lateSetup();
    lateAt('10:00');
    $late = app(SubmitLateAttendance::class);
    DailyAttendance::factory()->create(['user_id' => $user->id, 'date' => '2026-10-27', 'status' => AttendanceStatus::Present]);

    expect(fn () => $late->handle($user, '2026-10-27', 'Lupa absen kemarin', latePayload()))->toThrow(InvalidArgumentException::class, 'sudah tercatat Hadir');
    expect(fn () => $late->handle($user, '2026-10-26', 'tlt', latePayload()))->toThrow(InvalidArgumentException::class, 'alasan');
    expect(fn () => $late->handle($user, '2026-10-26', 'Lupa absen hari Senin', latePayload(['selfie' => null])))->toThrow(InvalidArgumentException::class, 'Swafoto wajib');

    $late->handle($user, '2026-10-26', 'Lupa absen hari Senin', latePayload());
    expect(fn () => $late->handle($user, '2026-10-26', 'Lupa absen hari Senin', latePayload()))->toThrow(InvalidArgumentException::class, 'sudah dikirim')
        ->and(collect($late->eligibleDates($user))->map->toDateString()->all())->toBe(['2026-10-28']);
});

test('disetujui pengajar: absen tercatat Terlambat dengan swafoto pengajuan, poin berjalan, peserta diberi tahu', function () {
    Notification::fake();
    Event::fake([DailyAttendanceRecorded::class]);
    [$user, $classroom] = lateSetup();
    lateAt('10:15');
    // Sudah ditandai Alpa oleh sistem; alasan panjang tidak boleh melewati kolom catatan absen (255 karakter).
    DailyAttendance::factory()->create(['user_id' => $user->id, 'date' => '2026-10-28', 'status' => AttendanceStatus::Absent, 'checked_in_at' => null]);
    $request = app(SubmitLateAttendance::class)->handle($user, '2026-10-28', str_repeat('Ban motor bocor di jalan menuju kampus. ', 20), latePayload());

    lateAt('11:00');
    app(ReviewLateAttendance::class)->handle($request, $classroom->teacher, true);

    $attendance = DailyAttendance::query()->where('user_id', $user->id)->whereDate('date', '2026-10-28')->first();
    expect($attendance->status)->toBe(AttendanceStatus::Late)
        ->and($attendance->approved_by)->toBe($classroom->teacher_id)
        ->and($attendance->approval_note)->toStartWith('Absen terlambat disetujui: Ban motor bocor')
        ->and(mb_strlen($attendance->approval_note))->toBeLessThanOrEqual(255)
        ->and($attendance->selfie_path)->toBe($request->selfie_path)
        ->and($attendance->checked_in_at->format('H:i'))->toBe('10:15')
        ->and($request->fresh()->status)->toBe(ReviewStatus::Approved);

    Event::assertDispatched(DailyAttendanceRecorded::class);
    Notification::assertSentTo($user, LateAttendanceReviewed::class);
    expect(fn () => app(ReviewLateAttendance::class)->handle($request->fresh(), $classroom->teacher, true))->toThrow(InvalidArgumentException::class, 'sudah ditinjau');
});

test('ditolak wajib beralasan dan absen tidak berubah', function () {
    Notification::fake();
    [$user, $classroom] = lateSetup();
    lateAt('10:15');
    $request = app(SubmitLateAttendance::class)->handle($user, '2026-10-27', 'Lupa absen kemarin', latePayload());

    expect(fn () => app(ReviewLateAttendance::class)->handle($request, $classroom->teacher, false, '  '))->toThrow(InvalidArgumentException::class, 'Alasan penolakan');

    app(ReviewLateAttendance::class)->handle($request, $classroom->teacher, false, 'Tidak terlihat di kelas kemarin.');

    expect($request->fresh())->status->toBe(ReviewStatus::Rejected)->review_note->toBe('Tidak terlihat di kelas kemarin.')
        ->and(DailyAttendance::query()->where('user_id', $user->id)->whereDate('date', '2026-10-27')->exists())->toBeFalse();
    Notification::assertSentTo($user, LateAttendanceReviewed::class);
});

test('hanya pengajar kelas peserta & admin program yang boleh meninjau', function () {
    [$user, $classroom] = lateSetup();
    $request = LateAttendanceRequest::factory()->for($user)->create(['date' => '2026-10-27']);

    expect($classroom->teacher->can('review', $request))->toBeTrue()
        ->and(programAdmin()->can('review', $request))->toBeTrue()
        ->and(teacher()->can('review', $request))->toBeFalse()
        ->and($user->can('review', $request))->toBeFalse()
        ->and(leader()->can('review', $request))->toBeFalse();
});

test('halaman peserta: absen ditutup → ajukan absen terlambat dengan alasan, lalu tampil di riwayat pengajuan', function () {
    Notification::fake();
    [$user] = lateSetup();
    lateAt('10:00');

    Livewire::actingAs($user)->test('pages::participant.attendance')
        ->assertSee('Absen hari ini sudah ditutup')
        ->assertSee('Ajukan untuk Rabu, 28 Okt (hari ini)')
        ->assertSee('Ajukan untuk Senin, 26 Okt')
        ->call('chooseLate', '2026-10-28')
        ->assertSet('lateDate', '2026-10-28')
        ->call('submitLate', latePayload())
        ->assertSet('lateError', 'Tuliskan alasan terlambat (minimal 5 karakter).')
        ->set('lateReason', 'Ban motor bocor di jalan menuju kampus.')
        ->call('submitLate', latePayload())
        ->assertSet('lateDate', '')
        ->assertSee('Pengajuan saya')
        ->assertSee('Menunggu')
        ->assertDontSee('Ajukan untuk Rabu, 28 Okt (hari ini)');

    expect(LateAttendanceRequest::query()->where('user_id', $user->id)->whereDate('date', '2026-10-28')->exists())->toBeTrue();

    // Tanggal di luar daftar yang boleh diajukan diabaikan.
    Livewire::actingAs($user)->test('pages::participant.attendance')->call('chooseLate', '2026-10-20')->assertSet('lateDate', '');
});

test('halaman pengajar: pengajuan menunggu tampil dengan peringatan dan bisa disetujui', function () {
    Notification::fake();
    [$user, $classroom] = lateSetup();
    lateAt('10:15');
    $request = app(SubmitLateAttendance::class)->handle($user, '2026-10-28', 'Ban motor bocor di jalan menuju kampus.', latePayload(['latitude' => 1.4705, 'longitude' => 124.8328]));

    Livewire::actingAs($classroom->teacher)->test('pages::manage.attendance')
        ->assertSee('Pengajuan absen terlambat')
        ->assertSee('Angel Lumowa')
        ->assertSee('Ban motor bocor di jalan menuju kampus.')
        ->assertSee('Di luar radius lokasi kelas')
        ->call('openReview', $request->id, false)
        ->call('review')
        ->assertHasErrors('reviewNote')
        ->call('openReview', $request->id, true)
        ->call('review')
        ->assertHasNoErrors()
        ->assertDontSee('data-test="late-requests"', false)
        ->assertSee('Manual: Absen terlambat disetujui: Ban motor bocor');

    expect($request->fresh()->status)->toBe(ReviewStatus::Approved);

    // Pengajar kelas lain tidak melihat & tidak bisa meninjau.
    $other = LateAttendanceRequest::factory()->for($user)->create(['date' => '2026-10-27']);
    Livewire::actingAs(teacher())->test('pages::manage.attendance')
        ->assertDontSee('Angel Lumowa')
        ->call('openReview', $other->id, true)
        ->assertForbidden();
});
