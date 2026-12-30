<?php

use App\Actions\Registrations\FindRegistration;
use App\Actions\Registrations\SubmitRegistration;
use App\Enums\RegistrationStatus;
use App\Models\Language;
use App\Models\Registration;
use App\Models\RegistrationPeriod;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * Formulir pendaftaran kelas magang di halaman umum dan cek statusnya.
 */

beforeEach(function () {
    Storage::fake('private');
    $this->travelTo('2027-01-20 10:00');
    $this->japanese = Language::factory()->create(['code' => 'ja', 'name' => 'Jepang']);
    $this->mandarin = Language::factory()->mandarin()->create();
});

function openPeriod(array $attributes = [], ?array $languages = null): RegistrationPeriod
{
    return RegistrationPeriod::factory()->forLanguages(...($languages ?? [test()->japanese, test()->mandarin]))->create($attributes + [
        'name' => 'Kelas magang Februari', 'opens_at' => '2027-01-15 08:00', 'closes_at' => '2027-01-31 17:00',
    ]);
}

function filledForm(array $overrides = []): Testable
{
    $form = Livewire::test('pages::public.registration');
    foreach ($overrides + [
        'language_id' => (string) test()->japanese->id, 'language_level' => 'none', 'name' => 'Maria  Contoh', 'phone' => '0812-3456-7890', 'email' => 'Maria@Contoh.id',
        'gender' => 'female', 'birth_date' => '2004-05-10', 'school_name' => 'Poltekkes Kemenkes Manado', 'major' => 'Keperawatan', 'consent' => true,
    ] as $field => $value) {
        $form->set($field, $value);
    }

    return $form;
}

test('halaman depan mengikuti keadaan periode pendaftaran', function () {
    $this->get('/')->assertSee('Pendaftaran belum dibuka')->assertDontSee(route('registration.create'));

    $period = openPeriod(['opens_at' => null, 'closes_at' => null]);
    $this->get('/')->assertSee('Tanggal pembukaan pendaftaran akan diumumkan di halaman ini.')->assertDontSee('Kelas yang bisa dipilih');

    $period->update(['opens_at' => '2027-01-25 08:00', 'closes_at' => '2027-01-31 17:00']);
    $this->get('/')->assertSee('Pendaftaran belum dibuka')->assertSee('Dibuka 25 Januari 2027 pukul 08.00 WITA sampai 31 Januari 2027 pukul 17.00 WITA.')->assertDontSee('href="'.route('registration.create').'"', false);

    $period->update(['opens_at' => '2027-01-15 08:00']);
    $this->get('/')->assertSee('Pendaftaran dibuka')->assertSee('Bahasa Jepang')->assertSee('href="'.route('registration.create').'"', false)->assertSee('Cek status pendaftaran');

    $this->travelTo('2027-02-01 08:00');
    $this->get('/')->assertSee('Pendaftaran sudah ditutup')->assertDontSee('href="'.route('registration.create').'"', false)->assertSee('Cek status pendaftaran');
});

test('formulir hanya tampil selama pendaftaran dibuka', function () {
    $this->get(route('registration.create'))->assertOk()->assertSee('Pendaftaran belum dibuka')->assertDontSee('data-test="registration-form"', false);

    $period = openPeriod(['min_age' => 18, 'requirements' => "Lulusan D3 atau S1\n\nBersedia magang di Jepang"]);
    $this->get(route('registration.create'))->assertOk()->assertSee('data-test="registration-form"', false)
        ->assertSee('Usia minimal 18 tahun.')->assertSee('Lulusan D3 atau S1')->assertSee('Bersedia magang di Jepang')->assertSee('Dibuka sampai 31 Januari 2027 pukul 17.00 WITA');

    $period->update(['closes_at' => '2027-01-20 09:00']);
    $this->get(route('registration.create'))->assertSee('Pendaftaran sudah ditutup')->assertDontSee('data-test="registration-form"', false);
});

test('pendaftar mengirim formulir dan mendapat kode', function () {
    $period = openPeriod();
    $form = filledForm()->call('submit')->assertHasNoErrors()->assertSee('Pendaftaran terkirim')->assertDispatched('registration-sent');

    $registration = Registration::query()->sole();
    expect($registration)
        ->registration_period_id->toBe($period->id)->language_id->toBe($this->japanese->id)
        ->name->toBe('Maria Contoh')->phone->toBe('6281234567890')->email->toBe('maria@contoh.id')
        ->status->toBe(RegistrationStatus::Submitted)->guardian_name->toBeNull()->locale->toBe('id')
        ->consent_version->toBe(config('wokabulari.consent_version'))
        ->and($registration->birth_date->toDateString())->toBe('2004-05-10')
        ->and($registration->consented_at)->not->toBeNull()
        ->and($registration->code)->toMatch('/^MG-[2-9A-HJKMNP-Z]{6}$/');

    $form->assertSee($registration->code)->assertSet('name', '')->assertSet('phone', '');
});

test('isian wajib dan persetujuan diperiksa di server', function () {
    openPeriod(['min_age' => 18]);

    Livewire::test('pages::public.registration')->call('submit')
        ->assertHasErrors(['language_id', 'language_level', 'name', 'phone', 'gender', 'birth_date', 'school_name', 'consent'])
        ->assertHasNoErrors(['email', 'major', 'motivation', 'guardian_name'])->assertDispatched('registration-invalid');

    filledForm(['birth_date' => '2009-06-01'])->call('submit')->assertHasErrors('birth_date')->assertSee('Usia minimal 18 tahun.');
    filledForm(['phone' => '0431-123'])->call('submit')->assertHasErrors('phone');
    filledForm(['language_id' => (string) Language::factory()->english()->create()->id])->call('submit')->assertHasErrors('language_id');
    filledForm(['consent' => false])->call('submit')->assertHasErrors('consent');

    expect(Registration::query()->count())->toBe(0);
});

test('pendaftar di bawah 18 tahun wajib mengisi orang tua atau wali', function () {
    openPeriod();
    $minor = ['birth_date' => '2010-03-01'];

    filledForm($minor)->assertSee('data-test="registration-guardian"', false)->call('submit')
        ->assertHasErrors(['guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_consent']);
    filledForm($minor + ['guardian_name' => 'Ibu Contoh', 'guardian_relationship' => 'mother', 'guardian_phone' => '0812-3456-7890', 'guardian_consent' => true])
        ->call('submit')->assertHasErrors('guardian_phone');
    filledForm($minor + ['guardian_name' => 'Ibu Contoh', 'guardian_relationship' => 'mother', 'guardian_phone' => '081311112222', 'guardian_consent' => true])
        ->call('submit')->assertHasNoErrors();

    expect(Registration::query()->sole())->guardian_name->toBe('Ibu Contoh')->guardian_phone->toBe('6281311112222')->guardian_consented_at->not->toBeNull();
});

test('data wali dari pendaftar dewasa tidak disimpan', function () {
    openPeriod();
    filledForm(['guardian_name' => 'Tidak Perlu', 'guardian_phone' => '081311112222'])->assertDontSee('data-test="registration-guardian"', false)->call('submit')->assertHasNoErrors();

    expect(Registration::query()->sole())->guardian_name->toBeNull()->guardian_phone->toBeNull();
});

test('satu No. HP hanya sekali per periode, walau ditulis berbeda', function () {
    $period = openPeriod();
    filledForm()->call('submit')->assertHasNoErrors();
    filledForm(['phone' => '+62 812 3456 7890', 'name' => 'Orang Lain'])->call('submit')->assertHasErrors('phone')->assertSee('No. HP ini sudah terdaftar di periode ini.');

    expect($period->registrations()->count())->toBe(1);
});

test('kelas terpilih sendiri bila hanya satu bahasa dibuka', function () {
    openPeriod(languages: [$this->mandarin]);

    Livewire::test('pages::public.registration')->assertSet('language_id', (string) $this->mandarin->id)->assertSee('Bahasa Mandarin')->assertDontSee('Bahasa Jepang');
});

test('dokumen mengikuti pengaturan panitia dan tersimpan di disk private', function () {
    // Livewire membuang unggahan sementara yang berumur lebih dari sehari, jadi tes ini memakai jam sebenarnya.
    $this->travelBack();
    openPeriod(['opens_at' => now()->subDay(), 'closes_at' => now()->addWeek(), 'documents' => [
        ['key' => 'ijazah01', 'label' => 'Ijazah', 'required' => true],
        ['key' => 'foto0001', 'label' => 'Pas foto', 'required' => false],
    ]]);

    filledForm()->assertSee('Pas foto')->call('submit')->assertHasErrors('files.ijazah01')->assertHasNoErrors('files.foto0001');
    filledForm(['files.ijazah01' => UploadedFile::fake()->create('ijazah.exe', 20, 'application/x-msdownload')])->call('submit')->assertHasErrors('files.ijazah01');
    filledForm(['files.ijazah01' => UploadedFile::fake()->create('ijazah.pdf', 6000, 'application/pdf')])->call('submit')->assertHasErrors('files.ijazah01');
    filledForm([
        'files.ijazah01' => UploadedFile::fake()->createWithContent('ijazah.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF"),
        'files.foto0001' => UploadedFile::fake()->image('foto.png', 300, 400),
    ])->call('submit')->assertHasNoErrors();

    $documents = Registration::query()->sole()->documents;
    expect($documents->pluck('label')->all())->toBe(['Ijazah', 'Pas foto'])
        ->and($documents->pluck('mime')->all())->toBe(['application/pdf', 'image/jpeg']);
    $documents->each(fn ($document) => Storage::disk('private')->assertExists($document->path));
});

test('tamu tidak bisa mengunggah berkas yang tidak diminta', function () {
    openPeriod();

    Livewire::test('pages::public.registration')->call('_startUpload', 'files.apasaja', [['name' => 'a.pdf', 'size' => 10, 'type' => 'application/pdf']], false)->assertForbidden();
});

test('formulir yang dibuka sebelum penutupan ditolak setelah ditutup', function () {
    $period = openPeriod();
    $form = filledForm();
    $this->travelTo('2027-01-31 17:01');
    $form->call('submit')->assertSee('Pendaftaran sudah ditutup');

    expect($period->registrations()->count())->toBe(0)
        ->and(fn () => app(SubmitRegistration::class)->handle($period, []))->toThrow(InvalidArgumentException::class, 'ditutup');
});

test('status dilihat dengan kode dan No. HP yang cocok', function () {
    $registration = Registration::factory()->for(openPeriod(), 'period')->for($this->japanese)->create(['code' => 'MG-7K3QX9', 'phone' => '6281234567890', 'name' => 'Maria Contoh']);
    $check = fn (string $code, string $phone) => Livewire::test('pages::public.registration-status')->set('code', $code)->set('phone', $phone)->call('check');

    $check('mg 7k3qx9', '0812 3456 7890')->assertHasNoErrors()->assertSee('Maria Contoh')->assertSee('Menunggu seleksi');
    $check('7K3QX9', '081234567890')->assertSee('Maria Contoh');
    $check('MG-7K3QX9', '081234567899')->assertHasErrors('code')->assertDontSee('Maria Contoh');

    $registration->update(['status' => RegistrationStatus::Rejected, 'review_note' => 'Catatan rahasia panitia']);
    $check('MG-7K3QX9', '081234567890')->assertSee('Belum diterima')->assertDontSee('Catatan rahasia panitia');

    $registration->update(['status' => RegistrationStatus::Accepted, 'user_id' => participant()->id]);
    $check('MG-7K3QX9', '081234567890')->assertSee('Akun Wokabulari sudah dibuat')->assertDontSee('sandi-awal-uji');
});

test('menebak kode dibatasi', function () {
    foreach (range(1, FindRegistration::MAX_PER_MINUTE) as $i) {
        rescue(fn () => app(FindRegistration::class)->handle('MG-22222'.$i, '081234567890', '10.0.0.1'), report: false);
    }

    expect(fn () => app(FindRegistration::class)->handle('MG-222222', '081234567890', '10.0.0.1'))->toThrow(InvalidArgumentException::class, 'Terlalu banyak percobaan');
});

test('formulir tersedia dalam bahasa Inggris, Jepang, dan Korea, termasuk pesan galat setelah dikirim', function () {
    openPeriod();

    $this->get(route('registration.create', ['lang' => 'en']))->assertOk()->assertSee('lang="en"', false)->assertSee('Send registration');
    $this->get(route('registration.create', ['lang' => 'ja']))->assertOk()->assertSee('lang="ja"', false)->assertSee('申し込みを送信')->assertSee('2027年1月31日');
    $this->get(route('registration.status'))->assertSee('申し込み状況を確認');
    $this->get(route('registration.create', ['lang' => 'ko']))->assertOk()->assertSee('lang="ko"', false)->assertSee('지원서 보내기')->assertSee('2027년 1월 31일');

    session()->put('locale', 'ko');
    filledForm(['name' => ''])->call('submit')->assertHasErrors('name')->assertSee('성명: 필수 항목입니다.');

    session()->put('locale', 'ja');
    filledForm(['name' => ''])->call('submit')->assertHasErrors('name')->assertSee('氏名を入力してください。');
    filledForm()->call('submit')->assertHasNoErrors()->assertSee('申し込みを受け付けました');

    expect(Registration::query()->sole()->locale)->toBe('ja');
});

test('semua teks formulir dan cek status punya terjemahan Inggris, Jepang, dan Korea', function () {
    $files = ['resources/views/pages/public/registration.blade.php', 'resources/views/pages/public/registration-status.blade.php', 'app/Http/Requests/RegistrationRequest.php',
        'app/Actions/Registrations/SubmitRegistration.php', 'app/Actions/Registrations/FindRegistration.php', 'app/Enums/RegistrationStatus.php', 'app/Enums/LanguageExperience.php'];
    preg_match_all("/__\('([^']+)'[,)]/", implode("\n", array_map(fn ($file) => file_get_contents(base_path($file)), $files)), $matches);
    $keys = array_unique($matches[1]);

    expect(count($keys))->toBeGreaterThan(80);
    foreach (['en', 'ja', 'ko'] as $locale) {
        $lines = json_decode(file_get_contents(lang_path("{$locale}.json")), true);
        expect(array_values(array_diff($keys, array_keys($lines), ['email'])))->toBe([], "Belum diterjemahkan ke {$locale}");
    }
});

test('data pribadi tidak pernah ikut ke alamat halaman bila formulir ditekan sebelum JavaScript siap', function () {
    openPeriod();

    foreach ([route('registration.create'), route('registration.status')] as $url) {
        $this->get($url)->assertOk()->assertSee('method="post" onsubmit="return false"', false);
    }
});
