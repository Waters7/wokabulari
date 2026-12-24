<?php

use App\Actions\Registrations\EnrollRegistration;
use App\Enums\RegistrationPhase;
use App\Enums\RegistrationStatus;
use App\Exports\RegistrationsExport;
use App\Models\Batch;
use App\Models\Classroom;
use App\Models\Language;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\RegistrationPeriod;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * Panitia mengatur periode, menyeleksi pendaftar, dan membuat akun peserta.
 */

beforeEach(function () {
    Storage::fake('private');
    $this->japanese = Language::factory()->create(['code' => 'ja', 'name' => 'Jepang']);
    $this->period = RegistrationPeriod::factory()->forLanguages($this->japanese)->create();
    $this->classroom = Classroom::factory()->for($this->japanese)
        ->for(Batch::factory()->create(['start_date' => today()->subWeek(), 'end_date' => today()->addMonths(3), 'is_active' => true]))->create(['name' => 'Kelas Magang A']);
});

function applicant(array $attributes = []): Registration
{
    return Registration::factory()->for(test()->period, 'period')->for(test()->japanese)->create($attributes);
}

test('hanya admin program dan pimpinan yang melihat pendaftar; pimpinan tidak bisa mengubah', function () {
    $registration = applicant(['name' => 'Maria Contoh']);
    $document = RegistrationDocument::factory()->for($registration)->create();
    Storage::disk('private')->put($document->path, '%PDF-1.4');
    $urls = [route('master.registrations'), route('master.registrations.show', $registration), route('master.registrations.excel', $this->period), route('master.registrations.document', $document)];

    foreach ([teacher(), participant(), staff()] as $user) {
        foreach ($urls as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    foreach ([programAdmin(), leader()] as $user) {
        foreach ($urls as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
    }

    $this->actingAs(leader())->get(route('master.registrations.periods'))->assertForbidden();
    Livewire::actingAs(leader())->test('pages::master.registration-show', ['registration' => $registration])
        ->assertDontSee('Batalkan keputusan')->call('accept')->assertForbidden();
    expect($registration->fresh()->status)->toBe(RegistrationStatus::Submitted);

    auth()->logout();
    $this->get(route('master.registrations.document', $document))->assertRedirect(route('login'));
});

test('admin program membuat periode dengan bahasa, syarat, dan dokumen', function () {
    $this->period->delete();
    $this->travelTo('2027-01-10 09:00');

    Livewire::actingAs(programAdmin())->test('pages::master.registration-periods')->call('create')
        ->set('form.name', 'Kelas magang Februari')->set('form.languages', [(string) $this->japanese->id])
        ->call('save')->assertHasNoErrors();
    $period = RegistrationPeriod::query()->sole();
    expect($period->phase())->toBe(RegistrationPhase::Draft);

    Livewire::actingAs(programAdmin())->test('pages::master.registration-periods')->call('edit', $period->id)
        ->assertSet('form.languages', [(string) $this->japanese->id])
        ->set('form.opens_at', '2027-01-15T08:00')->set('form.closes_at', '2027-01-31T17:00')->set('form.min_age', '18')->set('form.requirements', "Sehat\nLulus SMK")
        ->call('addDocument', 'KTP')->call('addDocument', 'Pas foto')->call('addDocument', 'Salah')->call('removeDocument', 2)->set('form.documents.1.required', false)
        ->call('save')->assertHasNoErrors();

    $period->refresh();
    expect($period->phase())->toBe(RegistrationPhase::Upcoming)
        ->and($period->opens_at->format('Y-m-d H:i'))->toBe('2027-01-15 08:00')
        ->and($period->min_age)->toBe(18)->and($period->requirementList())->toBe(['Sehat', 'Lulus SMK'])
        ->and(collect($period->requestedDocuments())->map(fn ($d) => [$d['label'], $d['required']])->all())->toBe([['KTP', true], ['Pas foto', false]]);

    $this->travelTo('2027-01-15 08:00:01');
    expect($period->phase())->toBe(RegistrationPhase::Open);
});

test('tanggal periode diperiksa: berpasangan, berurutan, dan tidak bertumpuk', function () {
    $form = fn (string $opens, string $closes) => Livewire::actingAs(programAdmin())->test('pages::master.registration-periods')->call('create')
        ->set('form.name', 'Periode lain')->set('form.languages', [(string) $this->japanese->id])->set('form.opens_at', $opens)->set('form.closes_at', $closes)->call('save');
    $at = fn ($date) => $date->format('Y-m-d\TH:i');

    $form($at(now()->addMonth()), '')->assertHasErrors('form.closes_at');
    $form($at(now()->addMonth()), $at(now()->addWeek()))->assertHasErrors('form.closes_at');
    $form($at(now()->addDay()), $at(now()->addMonth()))->assertHasErrors('form.opens_at')->assertSee('Tanggalnya bertumpuk dengan periode '.$this->period->name);
    $form($at(now()->addMonth()), $at(now()->addMonths(2)))->assertHasNoErrors();
});

test('periode yang sudah punya pendaftar tidak bisa dihapus', function () {
    applicant();
    Livewire::actingAs(programAdmin())->test('pages::master.registration-periods')->call('delete', $this->period->id);

    expect($this->period->fresh())->not->toBeNull();
});

test('daftar pendaftar disaring menurut status dan pencarian', function () {
    applicant(['name' => 'Maria Contoh', 'phone' => '6281234567890']);
    applicant(['name' => 'Yohanes Contoh']);
    Registration::factory()->accepted()->for($this->period, 'period')->for($this->japanese)->create(['name' => 'Sudah Diterima']);

    Livewire::actingAs(programAdmin())->test('pages::master.registrations')
        ->assertSee('Maria Contoh')->assertSee('Yohanes Contoh')->assertDontSee('Sudah Diterima')
        ->set('search', '0812-3456')->assertSee('Maria Contoh')->assertDontSee('Yohanes Contoh')
        ->set('search', '')->set('status', 'accepted')->assertSee('Sudah Diterima')->assertDontSee('Maria Contoh')
        ->set('status', 'all')->assertSee('Maria Contoh')->assertSee('Sudah Diterima');
});

test('pendaftar diterima lalu dibuatkan akun peserta dari datanya', function () {
    $admin = programAdmin();
    $registration = applicant(['name' => 'Maria Contoh', 'phone' => '6281234567890', 'email' => 'maria@contoh.id', 'gender' => 'female', 'birth_date' => '2010-02-03',
        'guardian_name' => 'Ibu Contoh', 'guardian_relationship' => 'mother', 'guardian_phone' => '6281311112222']);

    $page = Livewire::actingAs($admin)->test('pages::master.registration-show', ['registration' => $registration])->assertDontSee('Buat akun peserta')
        ->set('note', 'Nilai wawancara baik')->call('accept')->assertSee('Buat akun peserta')
        ->call('enroll')->assertHasErrors('classroom_id')
        ->set('classroom_id', (string) $this->classroom->id)->call('enroll')->assertHasNoErrors()->assertSee('data-test="account-card"', false);

    $registration->refresh();
    $user = $registration->user;
    expect($registration)->status->toBe(RegistrationStatus::Accepted)->reviewed_by->toBe($admin->id)->review_note->toBe('Nilai wawancara baik')
        ->and($user)->name->toBe('Maria Contoh')->phone->toBe('6281234567890')->email->toBe('maria@contoh.id')->must_change_password->toBeTrue()
        ->and($user->isParticipant())->toBeTrue()
        ->and(Hash::check('sandi-awal-uji', $user->password))->toBeTrue()
        ->and($user->profile)->school_name->toBe('Poltekkes Kemenkes Manado')->guardian_phone->toBe('6281311112222')->lives_in_dorm->toBeFalse()
        ->and($user->profile->birth_date->toDateString())->toBe('2010-02-03')
        ->and($user->classrooms->pluck('id')->all())->toBe([$this->classroom->id]);

    // Setelah akun ada, keputusan dan penghapusan terkunci.
    $page->call('reject');
    expect($registration->fresh()->status)->toBe(RegistrationStatus::Accepted);
    $page->call('delete')->assertForbidden();
});

test('peserta lama dengan No. HP yang sama memakai akunnya dan profilnya tidak ditimpa', function () {
    $user = participant();
    $user->update(['phone' => '6281234567890', 'name' => 'Nama Lama']);
    $registration = applicant(['phone' => '6281234567890', 'name' => 'Nama Baru', 'status' => RegistrationStatus::Accepted]);
    $count = User::query()->count();

    $result = app(EnrollRegistration::class)->handle($registration, $this->classroom, true, programAdmin());

    expect($result['created'])->toBeFalse()->and($registration->fresh()->user_id)->toBe($user->id)
        ->and($user->fresh()->name)->toBe('Nama Lama')->and($user->classrooms()->pluck('classrooms.id')->all())->toBe([$this->classroom->id])
        ->and(User::query()->count())->toBe($count + 1); // hanya admin program di atas
});

test('pembuatan akun ditolak bila belum diterima, beda bahasa, sudah ada, atau No. HP milik staf', function () {
    $admin = programAdmin();
    $enroll = fn (Registration $registration, ?Classroom $classroom = null) => app(EnrollRegistration::class)->handle($registration, $classroom ?? $this->classroom, false, $admin);

    expect(fn () => $enroll(applicant()))->toThrow(InvalidArgumentException::class, 'Terima dulu')
        ->and(fn () => $enroll(applicant(['status' => RegistrationStatus::Accepted]), Classroom::factory()->create()))->toThrow(InvalidArgumentException::class, 'bukan untuk bahasa');

    $teacher = teacher();
    $teacher->update(['phone' => '6281200001111']);
    expect(fn () => $enroll(applicant(['status' => RegistrationStatus::Accepted, 'phone' => '6281200001111'])))->toThrow(InvalidArgumentException::class, 'bukan peserta');

    $done = applicant(['status' => RegistrationStatus::Accepted]);
    $enroll($done);
    expect(fn () => $enroll($done))->toThrow(InvalidArgumentException::class, 'sudah ada');
});

test('email yang sudah dipakai akun lain tidak menghalangi pembuatan akun', function () {
    teacher()->update(['email' => 'sama@contoh.id']);
    $result = app(EnrollRegistration::class)->handle(applicant(['status' => RegistrationStatus::Accepted, 'email' => 'sama@contoh.id']), $this->classroom, false, programAdmin());

    expect($result['email_taken'])->toBeTrue()->and($result['user']->email)->toBeNull();
});

test('menghapus pendaftar juga menghapus berkasnya', function () {
    $registration = applicant();
    $document = RegistrationDocument::factory()->for($registration)->create();
    Storage::disk('private')->put($document->path, '%PDF-1.4');

    Livewire::actingAs(programAdmin())->test('pages::master.registration-show', ['registration' => $registration])->call('delete')->assertRedirect();

    expect(Registration::query()->count())->toBe(0)->and(RegistrationDocument::query()->count())->toBe(0);
    Storage::disk('private')->assertMissing($document->path);
});

test('isian pendaftar tidak pernah menjadi rumus di Excel', function () {
    applicant(['name' => '=HYPERLINK("http://contoh.id","klik")', 'motivation' => '+1+1']);

    $path = tempnam(sys_get_temp_dir(), 'wk').'.xlsx';
    file_put_contents($path, Excel::raw(new RegistrationsExport($this->period), Maatwebsite\Excel\Excel::XLSX));
    $sheet = IOFactory::load($path)->getActiveSheet();
    unlink($path);

    expect($sheet->getCell('F2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell('F2')->getValue())->toStartWith('=HYPERLINK')
        ->and($sheet->getCell('G2')->getValue())->toStartWith('08');
});
