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

    public static function apply(?string $locale): string
    {
        $locale = self::isSupported($locale) ? $locale : config('app.locale');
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
