<?php

use App\Enums\SessionStatus;
use App\Models\Batch;
use App\Models\Classroom;
use App\Models\Language;
use App\Models\LearningSession;
use App\Support\Testimonials;

function landingClassroom(array $batch = []): Classroom
{
    return Classroom::factory()->for(Batch::factory()->state($batch))->for(Language::factory()->mandarin())
        ->withParticipants(3)->create(['name' => 'Kelas Rahasia', 'level' => 'Dasar']);
}

test('tamu melihat halaman depan berbahasa Indonesia dengan tombol masuk', function () {
    $this->get('/')->assertOk()
        ->assertSee('lang="id"', false)
        ->assertSeeTextInOrder(['Kaya Kosakata,', 'Torang Go Global!'])
        ->assertSee(route('login'), false)
        ->assertSee('Pendaftaran belum dibuka');
});

test('pengguna yang sudah masuk langsung ke beranda', function () {
    $this->actingAs(teacher())->get('/')->assertRedirect(route('dashboard'));
});

test('halaman depan menampilkan kelas berjalan tanpa nama orang', function () {
    $this->travelTo('2026-12-01 09:00');
    $classroom = landingClassroom(['start_date' => '2026-10-23', 'end_date' => '2027-01-17']);
    $classroom->participants()->first()->update(['is_active' => false]);
    LearningSession::factory()->count(4)->for($classroom)->create(['status' => SessionStatus::Completed]);
    LearningSession::factory()->for($classroom)->create(['status' => SessionStatus::Cancelled]);

    $response = $this->get('/')->assertOk()
        ->assertSee('Kelas Bahasa Mandarin')
        ->assertSee('Sedang berjalan sampai 17 Januari 2027.')
        ->assertSeeInOrder(['Peserta', '2', 'Sesi belajar selesai', '4']);

    foreach ($classroom->participants()->get()->push($classroom->teacher) as $person) {
        $response->assertDontSee($person->name);
    }
});

test('kelas yang belum mulai menampilkan tanggal mulai', function () {
    $this->travelTo('2026-12-01 09:00');
    landingClassroom(['start_date' => '2027-02-01', 'end_date' => '2027-04-30']);

    $this->get('/')->assertSee('Dimulai 1 Februari 2027.')->assertDontSee('Sesi belajar selesai');
});

test('tanpa kelas berjalan, halaman depan menyebut kelas yang terakhir selesai', function () {
    $this->travelTo('2026-12-23 09:00');
    $this->get('/')->assertSee('Belum ada kelas yang berjalan.')->assertDontSee('Kelas terakhir');

    landingClassroom(['start_date' => '2026-10-23', 'end_date' => '2026-12-21']);

    $this->get('/')->assertSee('Kelas terakhir, Bahasa Mandarin, selesai pada 21 Desember 2026.')
        ->assertDontSee('Kelas Bahasa Mandarin');
});

test('angkatan nonaktif tidak tampil sebagai kelas berjalan', function () {
    landingClassroom(['is_active' => false]);

    $this->get('/')->assertSee('Belum ada kelas yang berjalan.');
});

test('halaman depan tersedia dalam bahasa Inggris dan Jepang, dan pilihannya diingat', function (string $locale, string $status) {
    $this->get(route('home', ['lang' => $locale]))->assertOk()
        ->assertSee('lang="'.$locale.'"', false)
        ->assertSee($status);

    $this->get('/')->assertSee($status);
})->with([
    'Inggris' => ['en', 'Registration is not open yet'],
    'Jepang' => ['ja', '申し込みはまだ始まっていません'],
]);

test('tanggal di halaman Jepang memakai format Jepang', function () {
    $this->travelTo('2026-12-01 09:00');
    landingClassroom(['start_date' => '2026-10-23', 'end_date' => '2027-01-17']);

    $this->get('/?lang=ja')->assertSee('中国語クラス')->assertSee('2027年1月17日');
});

test('bahasa yang tidak didukung diabaikan', function (mixed $lang) {
    $this->get(route('home', ['lang' => $lang]))->assertOk()->assertSee('lang="id"', false);
})->with(['fr', [['ja']]]);

test('pilihan Jepang tampil sebagai Inggris di halaman masuk dan tidak mengubah bahasa akun', function () {
    $user = participant();

    $this->get('/?lang=ja');
    $this->get(route('login'))->assertOk()->assertSee('lang="en"', false);
    $this->post(route('login.store'), ['login' => $user->username, 'password' => 'password'])->assertSessionHasNoErrors();

    expect($user->fresh()->locale)->toBe('id');
});

test('semua teks halaman depan punya terjemahan Inggris dan Jepang', function () {
    $source = file_get_contents(resource_path('views/landing.blade.php')).file_get_contents(resource_path('views/components/partner-logos.blade.php'));
    // Varian penuh logo mitra tidak dipakai di halaman depan.
    $source = preg_replace('/@else\s*<div \{\{ \$attributes.*$/s', '', $source);
    preg_match_all("/__\('([^']+)'/", $source, $matches);
    $keys = array_unique([...$matches[1], ...Testimonials::QUOTES, 'Inggris', 'Mandarin', 'Jepang', 'Jerman', 'Dasar', 'Menengah']);

    expect(count($keys))->toBeGreaterThan(25);
    foreach (['en', 'ja'] as $locale) {
        $lines = json_decode(file_get_contents(lang_path("{$locale}.json")), true);
        expect(array_values(array_diff($keys, array_keys($lines))))->toBe([], "Belum diterjemahkan ke {$locale}");
    }
});

test('terjemahan Jepang memakai placeholder yang sama', function () {
    foreach (json_decode(file_get_contents(lang_path('ja.json')), true) as $key => $value) {
        preg_match_all('/:[a-z_]+/', $key, $expected);
        preg_match_all('/:[a-z_]+/', $value, $actual);
        expect(collect($actual[0])->sort()->values()->all())->toBe(collect($expected[0])->sort()->values()->all(), $key);
    }
});
