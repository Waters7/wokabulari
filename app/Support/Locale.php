<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Request;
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

    /** Bahasa halaman umum: ?lang= diingat di sesi, lalu pilihan sesi, lalu bahasa akun. */
    public static function applyPublic(Request $request): string
    {
        $chosen = $request->query('lang');
        if (is_string($chosen) && self::isLanding($chosen)) {
            session()->put('locale', $chosen);
        }

        return self::applyLanding(session('locale') ?? $request->user()?->locale);
    }

    /** Tanggal lengkap di halaman umum, mis. 24 Oktober 2026 / 2026年10月24日. */
    public static function longDate(CarbonInterface $date): string
    {
        return App::getLocale() === 'ja' ? $date->locale('ja')->isoFormat('LL') : tanggal($date, 'j F Y');
    }

    /** Tanggal lengkap dan jam WITA di halaman umum; titik dua untuk jam di luar bahasa Indonesia. */
    public static function longDateTime(CarbonInterface $date): string
    {
        return __(':date pukul :time WITA', ['date' => self::longDate($date), 'time' => $date->format(App::getLocale() === 'id' ? 'H.i' : 'H:i')]);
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
