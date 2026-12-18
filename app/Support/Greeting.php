<?php

namespace App\Support;

/**
 * Sapaan untuk beranda.
 */
class Greeting
{
    public static function forNow(?string $name = null): string
    {
        $hour = (int) now()->format('G');

        $time = match (true) {
            $hour < 11 => __('Selamat pagi'),
            $hour < 15 => __('Selamat siang'),
            $hour < 18 => __('Selamat sore'),
            default => __('Selamat malam'),
        };

        // "Bapak Yosef Lumowa" → "Bapak Yosef" (sapaan ikut nama depan).
        $words = $name ? preg_split('/\s+/', trim($name)) : [];
        $first = $words ? (in_array(strtolower($words[0]), ['bapak', 'ibu', 'pak', 'bu', 'bpk'], true) && isset($words[1]) ? $words[0].' '.$words[1] : $words[0]) : null;

        return $first ? "{$time}, {$first}!" : "{$time}!";
    }

    public static function tagline(): string
    {
        $lines = [
            __('Sudah siap belajar hari ini?'),
            __('Ayo, kita belajar bersama!'),
            __('Satu kata baru hari ini, satu langkah ke dunia.'),
            __('Kaya Kosakata, Torang Go Global!'),
            __('Jangan lupa absen dan kumpulkan tugas!'),
        ];

        return $lines[now()->dayOfYear % count($lines)];
    }
}
