<?php

use App\Support\Locale;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;

test('bahasa bawaan adalah Indonesia', function () {
    $user = teacher();

    expect($user->fresh()->locale)->toBe('id')
        ->and($user->preferredLocale())->toBe('id');

    $this->actingAs($user)->get(route('appearance.edit'))
        ->assertOk()
        ->assertSee('lang="id"', false);
});

test('pengguna bisa memilih bahasa Inggris di pengaturan tampilan', function () {
    $user = participant();

    Livewire::actingAs($user)
        ->test('pages::settings.appearance')
        ->set('locale', 'en')
        ->assertRedirect(route('appearance.edit'));

    expect($user->fresh()->locale)->toBe('en');

    $this->actingAs($user->fresh())->get(route('appearance.edit'))
        ->assertOk()
        ->assertSee('lang="en"', false);
});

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
});

test('kunci terjemahan Inggris memakai placeholder yang sama', function () {
    $en = json_decode(file_get_contents(lang_path('en.json')), true);
    $placeholders = function (string $text): array {
        preg_match_all('/:[a-z][a-z0-9_]*/i', $text, $m);
        $found = array_values(array_unique($m[0]));
        sort($found);

        return $found;
    };

    foreach ($en as $key => $value) {
        expect($placeholders($value))->toBe($placeholders($key), "Placeholder berbeda untuk: {$key}");
    }
});

test('format angka dan durasi mengikuti bahasa', function () {
    App::setLocale('id');
    expect(angka(1234.5, 1))->toBe('1.234,5')->and(poin(7.5))->toBe('7,5')->and(durasi(212))->toBe('3 j 32 mnt');

    App::setLocale('en');
    expect(angka(1234.5, 1))->toBe('1,234.5')->and(poin(7.5))->toBe('7.5')->and(poin(10))->toBe('10')->and(durasi(45))->toBe('45 min');
});
