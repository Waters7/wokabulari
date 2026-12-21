<?php

// Rute publik (tanpa login)

use Illuminate\Support\Facades\Route;

// Pendaftaran wali dengan kode undangan
Route::livewire('wali/daftar/{code?}', 'pages::guardian.register')->name('guardian.register')->middleware('guest');

// Absen QR tanpa login untuk acara (mis. penutupan); jam buka/tutup diperiksa di server.
Route::livewire('hadir/{token}', 'pages::public.checkin')->name('checkin.public')->where('token', '[A-Za-z0-9]{32}');
