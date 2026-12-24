<?php

use App\Actions\Batches\ArchiveBatch;
use App\Enums\DormAttendanceStatus;
use App\Enums\MealType;
use App\Enums\PublishStatus;
use App\Enums\ResultVisibility;
use App\Enums\SessionStatus;
use App\Enums\StaffUnit;
use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\Batch;
use App\Models\Classroom;
use App\Models\DailyAttendance;
use App\Models\DormAttendance;
use App\Models\DormRoomAssignment;
use App\Models\LearningSession;
use App\Models\Quiz;
use App\Models\User;
use App\Notifications\DormAbsenceNotification;
use App\Notifications\RatingReminderNotification;
use App\Services\DormRoster;
use App\Services\MealRoster;
use App\Services\Reports\ReportFilter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/** Angkatan 2026 (23 Okt – 21 Des) dengan satu kelas, dua peserta, dan seorang penghuni asrama; sekarang 24 Des 2026. */
beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-24 10:00', 'Asia/Makassar'));
    Notification::fake();

    $this->teacher = teacher();
    $this->old = Batch::factory()->create(['name' => 'Angkatan 1 2026', 'start_date' => '2026-10-23', 'end_date' => '2026-12-21']);
    $this->classroom = Classroom::factory()->for($this->old)->withParticipants(2)->create(['name' => 'Mandarin 2026', 'teacher_id' => $this->teacher->id]);
    [$this->ana, $this->budi] = $this->classroom->participants()->orderBy('users.id')->get()->all();

    $this->session = LearningSession::factory()->for($this->classroom)->create([
        'teacher_id' => $this->teacher->id, 'date' => '2026-12-18', 'topic' => 'Percakapan di Bandara', 'status' => SessionStatus::Completed,
    ]);
    $this->quiz = Quiz::factory()->for($this->classroom)->create([
        'teacher_id' => $this->teacher->id, 'title' => 'Posttest Akhir', 'closes_at' => null, 'result_visibility' => ResultVisibility::AfterClose,
    ]);
    $this->assignment = Assignment::factory()->for($this->classroom)->create(['teacher_id' => $this->teacher->id, 'title' => 'Menulis Hanzi', 'due_at' => '2026-12-10 21:00']);

    $this->room = DormRoomAssignment::factory()->create(['user_id' => $this->ana->id, 'check_in_date' => '2026-10-23']);
    $this->dormitory = $this->room->room->dormitory;
});
afterEach(fn () => Carbon::setTestNow());

function dormNight(User $user, string $date, array $attributes = []): DormAttendance
{
    return DormAttendance::query()->create([
        'user_id' => $user->id, 'dormitory_id' => test()->dormitory->id, 'date' => $date,
        'status' => DormAttendanceStatus::NotPresent, 'attempts' => 0, ...$attributes,
    ]);
}

function archiveOld(): void
{
    app(ArchiveBatch::class)->handle(test()->old, programAdmin());
}

test('mengarsipkan angkatan mencatat penghuni keluar tanpa menghapus data kegiatan', function () {
    $present = dormNight($this->ana, '2026-12-20', ['status' => DormAttendanceStatus::Confirmed, 'checked_in_at' => '2026-12-20 20:45']);
    $absentBefore = dormNight($this->ana, '2026-12-19');
    $auto = dormNight($this->ana, '2026-12-22');
    $manual = dormNight($this->ana, '2026-12-23', ['confirmed_by' => $this->teacher->id]);
    // Penghuni yang juga ikut angkatan aktif lain tetap di kamarnya.
    $next = Batch::factory()->create(['name' => 'Angkatan 2 2027', 'start_date' => '2027-01-11', 'end_date' => '2027-04-02']);
    $this->budi->classrooms()->attach(Classroom::factory()->for($next)->create());
    $stays = DormRoomAssignment::factory()->create(['user_id' => $this->budi->id, 'check_in_date' => '2026-10-23']);

    $result = app(ArchiveBatch::class)->handle($this->old, programAdmin());

    expect($result)->toBe(['rooms' => 1, 'nights' => 1])
        ->and($this->old->fresh()->isArchived())->toBeTrue()
        ->and($this->room->fresh()->check_out_date->toDateString())->toBe('2026-12-21')
        ->and($stays->fresh()->check_out_date)->toBeNull()
        ->and(DormAttendance::query()->pluck('id')->all())->toEqualCanonicalizing([$present->id, $absentBefore->id, $manual->id])
        ->and($auto->fresh())->toBeNull()
        ->and($this->ana->fresh()->is_active)->toBeTrue()
        ->and(LearningSession::query()->count())->toBe(1)
        ->and(Quiz::query()->count())->toBe(1);
});

test('tanggal keluar asrama tidak boleh di masa depan dan arsip tidak bisa diarsipkan dua kali', function () {
    expect(fn () => app(ArchiveBatch::class)->handle($this->old, programAdmin(), '2026-12-25'))->toThrow(InvalidArgumentException::class);
    archiveOld();
    expect(fn () => app(ArchiveBatch::class)->handle($this->old->fresh(), programAdmin()))->toThrow(InvalidArgumentException::class);
});

test('admin program melihat yang masih terbuka, mengarsipkan, lalu mengaktifkan lagi', function () {
    Assessment::factory()->create(['classroom_id' => $this->classroom->id, 'user_id' => $this->ana->id, 'status' => PublishStatus::Draft]);

    $page = Livewire::actingAs(programAdmin())->test('pages::master.batches')
        ->call('openArchive', $this->old->id)
        ->assertSet('leftDormOn', '2026-12-21')
        ->assertSeeHtml('data-test="archive-open-items"')
        ->assertSee('Penilaian periodik masih draf')
        ->set('leftDormOn', '2026-12-30')->call('archive')->assertHasErrors('leftDormOn')
        ->set('leftDormOn', '2026-12-22')->call('archive')->assertHasNoErrors();

    expect($this->old->fresh()->isArchived())->toBeTrue()
        ->and($this->room->fresh()->check_out_date->toDateString())->toBe('2026-12-22');

    $page->assertSee('Arsip')->call('reopen', $this->old->id);
    expect($this->old->fresh()->isArchived())->toBeFalse();
});

test('pengajar dan pimpinan tidak bisa mengarsipkan', function () {
    foreach ([teacher(), leader()] as $user) {
        expect($user->can('archive', $this->old))->toBeFalse();
        $this->actingAs($user)->get(route('master.batches'))->assertForbidden();
    }
});

test('angkatan baru yang dibuat dari form langsung aktif', function () {
    Livewire::actingAs(programAdmin())->test('pages::master.batches')
        ->call('create')->set('form.name', 'Angkatan 2 2027')->set('form.start_date', '2027-01-11')->set('form.end_date', '2027-04-02')
        ->call('save')->assertHasNoErrors();

    expect(Batch::query()->where('name', 'Angkatan 2 2027')->sole()->is_active)->toBeTrue()
        ->and((new Batch)->isArchived())->toBeFalse();
});

test('tanpa angkatan aktif, halaman pengajar langsung membuka arsip terakhir', function () {
    DailyAttendance::factory()->create(['user_id' => $this->ana->id, 'date' => '2026-12-21']);
    archiveOld();

    $as = fn (string $page) => Livewire::actingAs($this->teacher)->test($page)->assertSet('batch', $this->old->id)->assertSeeHtml('data-test="archive-notice"');

    $as('pages::teach.sessions')->assertSet('week', '2026-12-21')->call('shift', -1)->assertSee('Percakapan di Bandara')->assertDontSeeHtml('wire:click="create"');
    $as('pages::teach.assignments')->assertSee('Menulis Hanzi')->assertDontSeeHtml('wire:click="create"');
    $as('pages::teach.quizzes')->assertSet('tab', 'past')->assertSee('Posttest Akhir')->assertDontSeeHtml('wire:click="create"');
    $as('pages::teach.assessments')->assertSee($this->ana->name)->assertDontSee('Simpan draf');
    $as('pages::teach.score-recap')->assertSee('Mandarin 2026')->assertSee('Posttest Akhir');
    $as('pages::manage.attendance')->assertSet('date', '2026-12-21')->assertSee($this->ana->name)->assertDontSeeHtml('wire:click="openMark(');
});

test('saat angkatan baru berjalan, arsip dibuka lewat pilihan angkatan', function () {
    archiveOld();
    $next = Batch::factory()->create(['name' => 'Angkatan 2 2027', 'start_date' => '2026-12-22', 'end_date' => '2027-03-31']);
    Classroom::factory()->for($next)->create(['name' => 'Jepang 2027', 'teacher_id' => $this->teacher->id]);

    Livewire::actingAs($this->teacher)->test('pages::teach.quizzes')
        ->assertSet('batch', null)->assertSee('Jepang 2027')->assertDontSee('Posttest Akhir')->assertSeeHtml('wire:click="create"')
        ->assertSee('Arsip: Angkatan 1 2026')
        ->set('batch', $this->old->id)->assertSee('Posttest Akhir')->assertDontSee('Jepang 2027')->assertDontSeeHtml('wire:click="create"');

    // Tautan ke kelas lama langsung membuka arsipnya.
    Livewire::withQueryParams(['kelas' => $this->classroom->id])->actingAs($this->teacher)->test('pages::teach.score-recap')
        ->assertSet('batch', $this->old->id)->assertSee('Mandarin 2026');

    // Pengajar yang tidak mengajar di angkatan lama tidak melihat pilihan arsipnya.
    Livewire::actingAs(teacher())->test('pages::teach.quizzes')->assertDontSee('Arsip: Angkatan 1 2026');
});

test('sesi, quiz, tugas, penilaian, dan absen arsip hanya bisa dibaca', function () {
    expect($this->teacher->can('update', $this->session))->toBeTrue()
        ->and($this->ana->can('take', $this->quiz))->toBeTrue()
        ->and($this->quiz->resultsVisible())->toBeFalse();
    archiveOld();

    [$session, $quiz, $assignment, $classroom] = [$this->session->fresh(), $this->quiz->fresh(), $this->assignment->fresh(), $this->classroom->fresh()];
    expect($this->teacher->can('view', $session))->toBeTrue()
        ->and($this->teacher->can('update', $session))->toBeFalse()
        ->and($this->teacher->can('assess', $session))->toBeFalse()
        ->and($this->teacher->can('view', $quiz))->toBeTrue()
        ->and($this->teacher->can('update', $quiz))->toBeFalse()
        ->and($this->teacher->can('update', $assignment))->toBeFalse()
        ->and($this->teacher->can('viewClass', [Assessment::class, $classroom]))->toBeTrue()
        ->and($this->teacher->can('manage', [Assessment::class, $classroom]))->toBeFalse()
        ->and(programAdmin()->can('approve', [DailyAttendance::class, $this->ana->fresh()]))->toBeFalse()
        ->and($this->ana->can('take', $quiz))->toBeFalse()
        ->and($this->ana->can('submit', $assignment))->toBeFalse()
        ->and($quiz->isOpen())->toBeFalse()
        ->and($quiz->resultsVisible())->toBeTrue();

    // Halaman rincian tetap terbuka, tetapi tombol dan aksi ubahnya tidak ada.
    $this->actingAs($this->teacher);
    Livewire::test('pages::teach.session-show', ['session' => $session])->assertOk()->assertSeeHtml('data-test="archive-notice"');
    Livewire::test('pages::teach.quiz-show', ['quiz' => $quiz])->assertSeeHtml('data-test="archive-notice"')
        ->assertDontSeeHtml('data-test="quiz-settings"')->assertDontSeeHtml('data-test="quiz-relocate"')->assertSeeHtml('data-test="quiz-print"')
        ->call('close')->assertForbidden();
    Livewire::test('pages::teach.assignment-show', ['assignment' => $assignment])->assertSet('filter', 'all')->assertDontSee('Simpan nilai')
        ->call('grade')->assertForbidden();
    $this->get(route('teach.grading'))->assertOk();

    // Form tidak menerima kelas arsip walau dikirim langsung.
    Livewire::actingAs($this->teacher)->test('pages::teach.assignments')
        ->set('form.classroom_id', $this->classroom->id)->set('form.title', 'Tugas susulan')->set('form.instructions', 'Tulis lima kalimat.')
        ->call('save')->assertForbidden();
});

test('peserta angkatan lama tetap bisa membuka semua halamannya', function () {
    archiveOld();
    Batch::factory()->create(['start_date' => '2026-12-22', 'end_date' => '2027-03-31']);
    $this->actingAs($this->ana);

    foreach (['dashboard', 'participant.class', 'participant.dorm', 'attendance.daily', 'attendance.history', 'materials.index', 'leave.index', 'grades.index',
        'assignments.index', 'quizzes.index', 'ratings.index', 'points.index', 'dorm.attendance', 'dorm.exit.index', 'dorm.requests.index', 'meals.index', 'leaderboard', 'announcements.index'] as $route) {
        $this->get(route($route))->assertOk();
    }

    $this->get(route('assignments.show', $this->assignment))->assertOk()->assertSee('Menulis Hanzi');
    Livewire::test('pages::participant.quizzes')->assertDontSee('Mulai')->set('tab', 'done')->assertSee('Posttest Akhir');
    Livewire::test('pages::leaderboard')->assertSet('period', 'all')->assertSee($this->budi->name);
});

test('malam asrama yang lalu tetap menampilkan penghuninya, pengingat malam berhenti', function () {
    staff([StaffUnit::Dormitory]);
    dormNight($this->ana, '2026-12-15', ['status' => DormAttendanceStatus::Confirmed]);
    archiveOld();
    $roster = app(DormRoster::class);

    expect($roster->night($this->dormitory, Carbon::parse('2026-12-15'))->sole())
        ->user->id->toBe($this->ana->id)
        ->room->id->toBe($this->room->dorm_room_id)
        ->status->toBe(DormAttendanceStatus::Confirmed)
        ->and($roster->residents($this->dormitory, Carbon::parse('2026-12-20')))->toHaveCount(1)
        ->and($roster->residents($this->dormitory, Carbon::parse('2026-12-21')))->toHaveCount(0)
        ->and($roster->closeNight(Carbon::parse('2026-12-23')))->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-12-24 22:30', 'Asia/Makassar'));
    $this->artisan('app:dorm-attendance-alerts')->assertSuccessful();
    $this->artisan('app:rating-reminders')->assertSuccessful();
    Notification::assertNotSentTo(User::all(), DormAbsenceNotification::class);
    Notification::assertNotSentTo(User::all(), RatingReminderNotification::class);
});

test('penerima konsumsi mengikuti angkatan pada tanggalnya', function () {
    archiveOld();
    $roster = app(MealRoster::class);

    expect($roster->participants())->toHaveCount(0)
        ->and($roster->participants(null, Carbon::parse('2026-12-10')))->toHaveCount(2)
        ->and($roster->isEligible($this->ana, MealType::Lunch))->toBeFalse();

    $next = Batch::factory()->create(['start_date' => '2026-12-22', 'end_date' => '2027-03-31']);
    Classroom::factory()->for($next)->withParticipants(3)->create();
    expect($roster->participants())->toHaveCount(3)
        ->and($roster->participants(null, Carbon::parse('2026-12-10')))->toHaveCount(2);
});

test('daftar peserta memisahkan angkatan lama, laporan angkatan lama tetap berisi', function () {
    archiveOld();
    $next = Batch::factory()->create(['start_date' => '2026-12-22', 'end_date' => '2027-03-31']);
    Classroom::factory()->for($next)->withParticipants(1)->create();
    $noClass = participant();

    Livewire::actingAs(programAdmin())->test('pages::master.participants')
        ->assertSee($noClass->name)->assertDontSee($this->ana->name)
        ->set('batch', $this->old->id)->assertSee($this->ana->name)->assertSee('Mandarin 2026')->assertDontSee($noClass->name);

    expect(ReportFilter::make('2026-10-23', '2026-12-21', $this->old->id)->participants())->toHaveCount(2);
    // Memilih angkatan lama memindahkan tanggal laporan ke masa angkatan itu.
    Livewire::actingAs(programAdmin())->test('pages::reports.index')->assertSet('date', '2026-12-24')
        ->set('batchId', $this->old->id)->assertSet('date', '2026-12-21')->assertSet('from', '2026-12-01');
    Livewire::actingAs(leader())->test('pages::leader.dashboard')->assertSet('batchId', $next->id)
        ->set('batchId', $this->old->id)->assertSet('to', '2026-12-21')->assertSet('from', '2026-12-08');
});

test('peserta tanpa kelas tetap mudah ditemukan saat semua angkatan sudah diarsipkan', function () {
    archiveOld();
    $noClass = participant();

    Livewire::actingAs(programAdmin())->test('pages::master.participants')->assertSet('batch', $this->old->id)
        ->set('status', 'no_class')->assertSet('batch', null)->assertSee($noClass->name)->assertDontSee($this->ana->name);
    // Dasbor pimpinan membuka angkatan terakhir, bukan halaman kosong.
    Livewire::actingAs(leader())->test('pages::leader.dashboard')->assertSet('batchId', $this->old->id)->assertSet('to', '2026-12-21');
});
