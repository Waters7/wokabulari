<?php

use App\Models\Classroom;

test('pita koneksi ada di halaman login dan halaman aplikasi', function () {
    $this->get(route('login'))->assertOk()->assertSee('offline-banner', false)->assertSee('Tidak ada koneksi');

    $participant = Classroom::factory()->withParticipants(1)->create()->participants()->first();

    $this->actingAs($participant)->get(route('appearance.edit'))->assertOk()
        ->assertSee('offline-banner', false)
        ->assertSee('Periksa mode pesawat, data seluler, atau Wi-Fi.');
});

test('alamat ketukan koneksi bisa dijangkau tanpa login', function () {
    $this->head('/up')->assertOk();
});
