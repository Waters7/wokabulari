<?php

use App\Enums\SessionStatus;
use App\Models\Batch;
use App\Models\Classroom;
use App\Models\Language;
use App\Models\LearningSession;
use App\Support\LandingWords;
use App\Support\Testimonials;
use Database\Factories\LanguageFactory;

function landingClassroom(array $batch = [], ?LanguageFactory $language = null): Classroom
{
    return Classroom::factory()->for(Batch::factory()->state($batch))->for($language ?? Language::factory()->mandarin())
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
    foreach (['2026-11-02', '2026-11-03', '2026-11-03', '2026-11-04'] as $date) {
        LearningSession::factory()->for($classroom)->create(['date' => $date, 'status' => SessionStatus::Completed]);
    }
    LearningSession::factory()->for($classroom)->create(['status' => SessionStatus::Cancelled]);

    $response = $this->get('/')->assertOk()
        ->assertSee('Kelas Bahasa Mandarin')
        ->assertSee('Sedang berjalan sampai 17 Januari 2027.')
        ->assertSeeInOrder(['Peserta</dt>', '>2</dd>', 'Hari belajar</dt>', '>3</dd>', 'Sesi belajar selesai</dt>', '>4</dd>'], false);

    foreach ($classroom->participants()->get()->push($classroom->teacher) as $person) {
        $response->assertDontSee($person->name);
    }
});

test('kelas yang belum mulai menampilkan tanggal mulai', function () {
    $this->travelTo('2026-12-01 09:00');
    landingClassroom(['start_date' => '2027-02-01', 'end_date' => '2027-04-30']);

    $this->get('/')->assertSee('Dimulai 1 Februari 2027.')->assertDontSee('Hari belajar')->assertDontSee('Sesi belajar selesai');
});

test('tanpa kelas berjalan, halaman depan menyebut kelas yang terakhir selesai', function () {
    $this->travelTo('2026-12-23 09:00');
    $this->get('/')->assertSee('Belum ada kelas yang berjalan')->assertDontSee('Ini kelas yang terakhir selesai.');

    landingClassroom(['start_date' => '2026-10-23', 'end_date' => '2026-12-21']);

    landingClassroom(['start_date' => '2026-01-05', 'end_date' => '2026-03-31'], Language::factory()->english());

    $this->get('/')->assertSee('Ini kelas yang terakhir selesai.')
        ->assertSee('Kelas Bahasa Mandarin')->assertSee('Selesai pada 21 Desember 2026.')
        ->assertDontSee('Kelas Bahasa Inggris');
});

test('angkatan nonaktif tidak tampil sebagai kelas berjalan', function () {
    landingClassroom(['is_active' => false]);

    $this->get('/')->assertSee('Belum ada kelas yang berjalan');
});

test('halaman depan tersedia dalam bahasa Inggris, Jepang, dan Korea, dan pilihannya diingat', function (string $locale, string $status) {
    $this->get(route('home', ['lang' => $locale]))->assertOk()
        ->assertSee('lang="'.$locale.'"', false)
        ->assertSee($status);

    $this->get('/')->assertSee($status);
})->with([
    'Inggris' => ['en', 'Registration is not open yet'],
    'Jepang' => ['ja', '申し込みはまだ始まっていません'],
    'Korea' => ['ko', '아직 지원 기간이 아닙니다'],
]);

test('tanggal di halaman Jepang dan Korea memakai format bahasanya', function () {
    $this->travelTo('2026-12-01 09:00');
    landingClassroom(['start_date' => '2026-10-23', 'end_date' => '2027-01-17']);

    $this->get('/?lang=ja')->assertSee('中国語クラス')->assertSee('2027年1月17日');
    $this->get('/?lang=ko')->assertSee('중국어 반')->assertSee('2027년 1월 17일');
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

test('pilihan Korea tetap berbahasa Korea di halaman masuk dan tersimpan ke akun', function () {
    $user = participant();

    $this->get('/?lang=ko');
    $this->get(route('login'))->assertOk()->assertSee('lang="ko"', false)->assertSee('로그인 상태 유지');
    $this->post(route('login.store'), ['login' => $user->username, 'password' => 'password'])->assertSessionHasNoErrors();

    expect($user->fresh()->locale)->toBe('ko');
});

test('semua teks halaman depan punya terjemahan Inggris, Jepang, dan Korea', function () {
    $source = file_get_contents(resource_path('views/landing.blade.php')).file_get_contents(app_path('Support/LandingWords.php'));
    preg_match_all("/(?:__|teks)\('([^']+)'/", $source, $matches);
    $keys = array_unique([...$matches[1], ...Testimonials::QUOTES, 'Inggris', 'Mandarin', 'Jepang', 'Jerman', 'Korea', 'Dasar', 'Menengah']);

    expect(count($keys))->toBeGreaterThan(80);
    foreach (['en', 'ja', 'ko'] as $locale) {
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

test('logo Poltekkes dan Bergerak Inovatif Berdampak di atas, BP3MI di bagian mitra', function () {
    $html = $this->get('/')->assertOk()->getContent();
    [$header, $main] = explode('</header>', $html);

    expect($header)->toContain('images/logos/poltekkes.png', 'images/logos/bergerak-inovatif-berdampak.webp')->not->toContain('bp3mi')
        ->and($main)->toContain('data-test="landing-partners"', 'images/logos/bp3mi.png')
        ->and(public_path('images/logos/bergerak-inovatif-berdampak.webp'))->toBeFile();
});

test('kata di belanga punya arti dalam setiap bahasa halaman', function (string $locale) {
    app()->setLocale($locale);

    foreach (LandingWords::all() as $word) {
        expect($word['meaning'])->toBeString()->not->toBeEmpty()->not->toBe($word['text'])
            ->and($word['language'])->not->toBeEmpty();
    }
})->with(['id', 'en', 'ja', 'ko']);
