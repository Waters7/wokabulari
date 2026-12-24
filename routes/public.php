<?php

// Rute publik (tanpa login)

use Illuminate\Support\Facades\Route;

// Pendaftaran wali dengan kode undangan
Route::livewire('wali/daftar/{code?}', 'pages::guardian.register')->name('guardian.register')->middleware('guest');

// Absen QR tanpa login untuk acara (mis. penutupan); jam buka/tutup diperiksa di server.
Route::livewire('hadir/{token}', 'pages::public.checkin')->name('checkin.public')->where('token', '[A-Za-z0-9]{32}');

// Pendaftaran kelas magang; periode, bahasa, syarat, dan dokumen diatur panitia.
Route::livewire('daftar-magang', 'pages::public.registration')->name('registration.create');
Route::livewire('daftar-magang/status', 'pages::public.registration-status')->name('registration.status');
