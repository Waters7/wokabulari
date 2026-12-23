<?php

namespace App\Support;

/**
 * Kutipan peserta di halaman depan, dipilih dari jawaban terbuka survei penutupan Angkatan 1 (anonim).
 * Hanya ejaan yang dirapikan. Jangan memuat nama atau rincian yang bisa mengenali penulisnya.
 * Terjemahannya ada di lang/en.json dan lang/ja.json dengan kunci teks Indonesia.
 */
class Testimonials
{
    public const QUOTES = [
        'Tanpa program ini, mungkin sulit bagi kami untuk mendapatkan akses dan informasi untuk bekerja ke luar negeri.',
        'Pengalaman saat praktik lapangan sangat menyenangkan karena saya melayani para lansia dengan hati.',
        'Banyak praktik yang dipelajari, bisa berbicara bahasa Mandarin.',
        'Semoga lebih baik lagi, lebih banyak yang mengikuti karena program ini sangat bermanfaat.',
    ];

    /** @return list<string> kutipan dalam bahasa aktif */
    public static function all(): array
    {
        return array_map(fn (string $quote) => teks($quote), self::QUOTES);
    }
}
