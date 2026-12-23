<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/**
 * Bahasa antarmuka Wokabulari. Kunci terjemahan memakai teks Indonesia (lang/en.json berisi padanan Inggris).
 */
class Locale
{
    /** @return array<string, string> kode => nama bahasa */
    public static function options(): array
    {
        return config('wokabulari.locales');
    }

    public static function isSupported(?string $locale): bool
    {
        return $locale !== null && array_key_exists($locale, self::options());
    }

    /** @return array<string, string> kode => nama bahasa di halaman depan */
    public static function landingOptions(): array
    {
        return config('wokabulari.landing_locales');
    }

    public static function isLanding(?string $locale): bool
    {
        return $locale !== null && array_key_exists($locale, self::landingOptions());
    }

    /** Pilihan tamu untuk halaman selain halaman depan: bahasa yang hanya ada di halaman depan (Jepang) menjadi Inggris. */
    public static function forApp(?string $locale): ?string
    {
        return self::isLanding($locale) && ! self::isSupported($locale) ? 'en' : $locale;
    }

    public static function apply(?string $locale): string
    {
        return self::activate(self::isSupported($locale) ? $locale : null);
    }

    public static function applyLanding(?string $locale): string
    {
        return self::activate(self::isLanding($locale) ? $locale : null);
    }

    private static function activate(?string $locale): string
    {
        $locale ??= config('app.locale');
        App::setLocale($locale);
        Carbon::setLocale($locale);

        return $locale;
    }

    /**
     * Jalankan dalam bahasa Indonesia: dokumen resmi (PDF/Excel) selalu berbahasa Indonesia.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function document(Closure $callback): mixed
    {
        $previous = App::getLocale();
        self::apply('id');

        try {
            return $callback();
        } finally {
            self::apply($previous);
        }
    }
}
