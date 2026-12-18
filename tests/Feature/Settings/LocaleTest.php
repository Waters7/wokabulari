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
