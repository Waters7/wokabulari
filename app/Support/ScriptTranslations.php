<?php

namespace App\Support;

/**
 * Teks antarmuka yang ditulis skrip browser (kamera, GPS, rekaman suara, verifikasi wajah).
 *
 * Kuncinya teks Indonesia yang sama persis dengan di resources/js. Terjemahannya diambil dari
 * lang/{locale}.json dan disisipkan ke halaman sebagai <script id="js-i18n">. Bahasa Indonesia
 * tidak perlu kamus karena skrip memakai kuncinya apa adanya.
 */
final class ScriptTranslations
{
    public const KEYS = [
        // app.js: pemindai QR, kartu lencana, lokasi GPS
        'Kamera tidak dapat dibuka. Izinkan akses kamera atau ketik kode secara manual.',
        'Gambar belum bisa dibuat. Coba muat ulang halaman.',
        'Perangkat tidak mendukung GPS.',
        'Izin lokasi ditolak. Aktifkan lokasi di pengaturan browser.',
        'Lokasi tidak dapat diambil. Coba lagi di tempat terbuka.',
        // components/audio-recorder.js
        'Izin mikrofon ditolak. Aktifkan mikrofon untuk situs ini.',
        'Rekaman gagal diunggah. Coba lagi.',
        // components/class-camera.js
        'Unggahan gagal, kemungkinan sinyal lemah. Tekan "Coba unggah lagi" (foto tidak perlu diambil ulang) atau pindah ke tempat dengan sinyal lebih baik.',
        'Kamera tidak tersedia di perangkat/browser ini. Pakai "Unggah file".',
        'Kamera tidak bisa dibuka (izin ditolak atau dipakai aplikasi lain). Pakai "Unggah file".',
        'Foto tidak bisa diproses. Ambil ulang.',
        // components/face-capture.js
        'Kedipkan mata perlahan',
        'Toleh pelan ke kiri, lalu kembali lurus',
        'Toleh pelan ke kanan, lalu kembali lurus',
        'Ketuk "Buka kamera" untuk memulai.',
        'Menyiapkan kamera dan model wajah…',
        'Izin kamera ditolak. Aktifkan kamera untuk situs ini di pengaturan browser.',
        'Kamera tidak dapat dibuka.',
        'Wajah belum terlihat. :step',
        'Coba lagi: :step',
        'Bagus! Sekarang lihat lurus ke kamera…',
        'Hanya satu wajah yang boleh terlihat di kamera.',
        'Mengambil sampel :current dari :total… tetap lihat kamera.',
        'Mengambil lokasi GPS…',
        'Mengirim…',
        'Selesai.',
        'Gagal mengirim. Periksa koneksi lalu coba lagi.',
        'Izin lokasi ditolak. Aktifkan lokasi untuk situs ini.',
        'Lokasi tidak dapat diambil. Coba di tempat terbuka.',
        // modules/face.js
        'Kamera tidak tersedia. Buka lewat HTTPS dan izinkan akses kamera.',
        // modules/share-card.js
        'LENCANA BARU',
    ];

    /**
     * Kamus untuk bahasa aktif, atau kosong bila bahasa Indonesia.
     *
     * @return array<string, string>
     */
    public static function forCurrentLocale(): array
    {
        if (app()->getLocale() === 'id') {
            return [];
        }

        $dictionary = [];
        foreach (array_unique(self::KEYS) as $key) {
            $dictionary[$key] = (string) __($key);
        }

        return $dictionary;
    }
}
