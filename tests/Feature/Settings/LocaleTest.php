<?php

use App\Support\Locale;
use App\Support\UserGuide;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;
use Symfony\Component\Finder\Finder;

test('bahasa bawaan adalah Indonesia', function () {
    $user = teacher();

    expect($user->fresh()->locale)->toBe('id')
        ->and($user->preferredLocale())->toBe('id');

    $this->actingAs($user)->get(route('appearance.edit'))
        ->assertOk()
        ->assertSee('lang="id"', false);
});

test('pengguna bisa memilih bahasa lain di pengaturan tampilan', function (string $locale, string $title) {
    $user = participant();

    Livewire::actingAs($user)
        ->test('pages::settings.appearance')
        ->set('locale', $locale)
        ->assertRedirect(route('appearance.edit'));

    expect($user->fresh()->locale)->toBe($locale);

    $this->actingAs($user->fresh())->get(route('appearance.edit'))
        ->assertOk()
        ->assertSee('lang="'.$locale.'"', false)
        ->assertSee($title);
})->with([['en', 'Dark'], ['ko', '어둡게']]);

test('bahasa yang tidak didukung ditolak', function () {
    $user = teacher();

    Livewire::actingAs($user)
        ->test('pages::settings.appearance')
        ->set('locale', 'fr')
        ->assertSet('locale', 'id');

    expect($user->fresh()->locale)->toBe('id');

    $this->post(route('locale.update'), ['locale' => 'fr'])->assertSessionHasErrors('locale');
});

test('tamu bisa mengganti bahasa di halaman masuk', function () {
    $this->get(route('login'))->assertOk()->assertSee('data-test="locale-switcher"', false);

    $this->from(route('login'))->post(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect(route('login'))
        ->assertSessionHas('locale', 'en');

    $this->get(route('login'))->assertOk()->assertSee('lang="en"', false);
});

test('bahasa pilihan tamu ikut tersimpan ke akun saat login', function () {
    $user = participant();

    $this->from(route('login'))->post(route('locale.update'), ['locale' => 'en']);
    $this->post(route('login.store'), ['login' => $user->username, 'password' => 'password'])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->locale)->toBe('en');
});

test('ganti bahasa lewat rute juga tersimpan di akun', function () {
    $user = teacher();

    $this->actingAs($user)->from(route('dashboard'))
        ->post(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect(route('dashboard'));

    expect($user->fresh()->locale)->toBe('en');
});

test('tanggal mengikuti bahasa antarmuka', function () {
    $date = now()->setDate(2026, 10, 24);

    App::setLocale('id');
    expect(tanggal($date, 'j F Y'))->toBe('24 Oktober 2026');

    App::setLocale('en');
    expect(tanggal($date, 'j F Y'))->toBe('24 October 2026');

    App::setLocale('ko');
    expect(tanggal($date, 'j F Y'))->toBe('2026년 10월 24일')
        ->and(tanggal($date, 'j M'))->toBe('10월 24일')
        ->and(tanggal($date, 'l, j F Y'))->toBe('2026년 10월 24일 토요일')
        ->and(tanggal($date, 'D, j M'))->toBe('10월 24일 (토)')
        ->and(jam($date->setTime(8, 5)))->toBe('08:05');
});

test('dokumen resmi tetap berbahasa Indonesia', function () {
    Locale::apply('en');

    $inside = Locale::document(fn () => [App::getLocale(), tanggal(now()->setDate(2026, 10, 24), 'F')]);

    expect($inside)->toBe(['id', 'Oktober'])
        ->and(App::getLocale())->toBe('en');
});

test('teks berbilang memakai bentuk tunggal/jamak sesuai bahasa', function () {
    App::setLocale('en');
    expect(jumlah('(:day_count hari)', 1, ['day_count' => 1]))->toBe('(1 day)')
        ->and(jumlah('(:day_count hari)', 3, ['day_count' => 3]))->toBe('(3 days)')
        ->and(jumlah(':count poin', 2.5, ['count' => '2,5']))->toBe('2,5 points');

    App::setLocale('id');
    expect(jumlah('(:day_count hari)', 1, ['day_count' => 1]))->toBe('(1 hari)')
        ->and(__('Simpan'))->toBe('Simpan');

    App::setLocale('en');
    expect(__('Simpan'))->toBe('Save');

    App::setLocale('ko');
    expect(__('Simpan'))->toBe('저장')
        ->and(jumlah('(:day_count hari)', 1, ['day_count' => 1]))->toBe('(1일)')
        ->and(jumlah('(:day_count hari)', 3, ['day_count' => 3]))->toBe('(3일)');
});

test('kunci terjemahan memakai placeholder yang sama', function (string $locale) {
    $lines = json_decode(file_get_contents(lang_path("{$locale}.json")), true);
    $placeholders = function (string $text): array {
        preg_match_all('/:[a-z][a-z0-9_]*/i', $text, $m);
        $found = array_values(array_unique($m[0]));
        sort($found);

        return $found;
    };

    foreach ($lines as $key => $value) {
        expect($placeholders($value))->toBe($placeholders($key), "Placeholder berbeda untuk: {$key}");
    }
})->with(['en', 'ko']);

test('setiap teks antarmuka di kode punya terjemahan Korea', function () {
    $lines = json_decode(file_get_contents(lang_path('ko.json')), true);
    $missing = [];

    foreach (Finder::create()->files()->name('*.php')->in([app_path(), resource_path('views')]) as $file) {
        preg_match_all('/\b(?:__|teks|jumlah)\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'\s*[,)]/', $file->getContents(), $matches);

        foreach ($matches[1] as $key) {
            $key = stripslashes($key);
            // Kunci grup (mis. auth.failed) ada di lang/ko/*.php.
            if (trim($key) !== '' && ! isset($lines[$key]) && ! preg_match('/^[a-z-]+\.[a-z_.]+$/', $key)) {
                $missing[$key] = $file->getRelativePathname();
            }
        }
    }

    expect($missing)->toBe([]);
});

test('semua isi Panduan berubah mengikuti bahasa tampilan', function (string $locale) {
    $texts = function (string $locale): array {
        App::setLocale($locale);

        return Arr::where(Arr::dot(app(UserGuide::class)->guides()), fn (string $text, string $key) => ! str_ends_with($key, '.icon'));
    };
    $indonesian = $texts('id');

    expect(array_keys(array_intersect_assoc($texts($locale), $indonesian)))->toBe($locale === 'en' ? ['super_admin.title'] : []);
})->with(['en', 'ko']);

test('bahasa Korea menerjemahkan semua teks yang sudah ada di bahasa Inggris dan Indonesia', function () {
    $keys = fn (string $locale): array => array_keys(json_decode(file_get_contents(lang_path("{$locale}.json")), true));
    expect(array_values(array_diff([...$keys('en'), ...$keys('id'), ...$keys('ja')], $keys('ko'))))->toBe([]);

    // Pesan bawaan (validasi, masuk, atur ulang sandi) memakai susunan kunci yang sama dengan versi Indonesia.
    foreach (['auth', 'pagination', 'passwords', 'role-labels', 'validation'] as $file) {
        $lines = fn (string $locale): array => array_keys(Arr::dot(require lang_path("{$locale}/{$file}.php")));
        expect($lines('ko'))->toBe($lines('id'), $file);
    }
});

test('format angka dan durasi mengikuti bahasa', function () {
    App::setLocale('id');
    expect(angka(1234.5, 1))->toBe('1.234,5')->and(poin(7.5))->toBe('7,5')->and(durasi(212))->toBe('3 j 32 mnt');

    App::setLocale('en');
    expect(angka(1234.5, 1))->toBe('1,234.5')->and(poin(7.5))->toBe('7.5')->and(poin(10))->toBe('10')->and(durasi(45))->toBe('45 min');

    App::setLocale('ko');
    expect(angka(1234.5, 1))->toBe('1,234.5')->and(poin(7.5))->toBe('7.5')->and(durasi(212))->toBe('3시간 32분')->and(durasi(45))->toBe('45분');
});
