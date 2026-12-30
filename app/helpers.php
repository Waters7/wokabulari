<?php

use App\Services\SettingService;
use App\Support\Locale;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

if (! function_exists('teks')) {
    /**
     * Terjemahan teks antarmuka yang pasti string (kunci = teks Indonesia, lihat lang/en.json).
     *
     * @param  array<string, mixed>  $replace
     */
    function teks(string $key, array $replace = []): string
    {
        $line = __($key, $replace);

        return is_string($line) ? $line : $key;
    }
}

if (! function_exists('jumlah')) {
    /**
     * Teks berbilang (mis. "1 day" / "2 days") dalam bahasa aktif.
     * Terjemahan memakai format pilihan Laravel ("{1} :count day|[0,*] :count days");
     * kunci Indonesia tanpa "|" dipakai apa adanya. Tidak memakai trans_choice()
     * supaya tidak jatuh ke bahasa cadangan bila kunci tidak ada.
     *
     * @param  array<string, mixed>  $replace
     */
    function jumlah(string $key, int|float $number, array $replace = []): string
    {
        $line = app('translator')->getSelector()->choose(teks($key), $number, app()->getLocale());
        uksort($replace, fn ($a, $b) => mb_strlen((string) $b) <=> mb_strlen((string) $a));
        foreach ($replace as $name => $value) {
            $line = str_replace(':'.$name, (string) $value, $line);
        }

        return $line;
    }
}

if (! function_exists('tanggal')) {
    /**
     * Format tanggal singkat sesuai bahasa antarmuka, contoh: 24 Okt 2026 (en: 24 Oct 2026).
     */
    function tanggal(CarbonInterface|string|null $date, string $format = 'j M Y'): string
    {
        if (blank($date)) {
            return '–';
        }

        $date = $date instanceof CarbonInterface ? $date : Carbon::parse($date);

        return $date->locale(app()->getLocale())->translatedFormat(Locale::dateFormat($format));
    }
}

if (! function_exists('tanggal_panjang')) {
    /**
     * Format tanggal lengkap Indonesia, contoh: Sabtu, 24 Oktober 2026.
     */
    function tanggal_panjang(CarbonInterface|string|null $date): string
    {
        return tanggal($date, 'l, j F Y');
    }
}

if (! function_exists('tanggal_jam')) {
    /**
     * Format tanggal + jam WITA, contoh: 24 Okt 2026 07.45.
     */
    function tanggal_jam(CarbonInterface|string|null $date): string
    {
        return tanggal($date, 'j M Y H.i');
    }
}

if (! function_exists('jam')) {
    /**
     * Format jam Indonesia, contoh: 07.45 (ko: 07:45).
     */
    function jam(CarbonInterface|string|null $time): string
    {
        if (blank($time)) {
            return '–';
        }

        return ($time instanceof CarbonInterface ? $time : Carbon::parse($time))->format(Locale::dateFormat('H.i'));
    }
}

if (! function_exists('angka')) {
    /**
     * Format angka Indonesia (titik ribuan, koma desimal).
     */
    function angka(int|float|null $value, int $decimals = 0): string
    {
        // Indonesia: 1.234,5 · Inggris: 1,234.5
        [$decimal, $thousands] = app()->getLocale() === 'id' ? [',', '.'] : ['.', ','];

        return number_format((float) $value, $decimals, $decimal, $thousands);
    }
}

if (! function_exists('poin')) {
    /**
     * Poin tanpa nol desimal yang tidak perlu: 10 → "10", 7.5 → "7,5", 6.25 → "6,25".
     */
    function poin(int|float|null $value): string
    {
        return rtrim(rtrim(angka($value, 2), '0'), app()->getLocale() === 'id' ? ',' : '.');
    }
}

if (! function_exists('durasi')) {
    /**
     * Lama waktu dalam menit menjadi teks singkat: "45 mnt", "3 j 32 mnt".
     */
    function durasi(int $minutes): string
    {
        $hours = intdiv(max(0, $minutes), 60);
        $rest = max(0, $minutes) % 60;

        // Satuan Korea ditulis menempel pada angka: 3시간 32분.
        [$h, $m] = match (app()->getLocale()) {
            'en' => [' h', ' min'],
            'ko' => ['시간', '분'],
            default => [' j', ' mnt'],
        };

        return $hours > 0 ? $hours.$h.($rest > 0 ? " {$rest}{$m}" : '') : $rest.$m;
    }
}

if (! function_exists('setting')) {
    /**
     * Ambil nilai pengaturan sistem (tabel settings) dengan nilai bawaan dari config/wokabulari.php.
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return app(SettingService::class)->get($key, $default);
    }
}
