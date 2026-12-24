<?php

namespace App\Actions\Registrations;

use App\Models\Registration;
use App\Support\Phone;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

/**
 * Cek status pendaftaran dengan kode dan No. HP (keduanya harus cocok).
 */
class FindRegistration
{
    public const MAX_PER_MINUTE = 10;

    public function handle(string $code, string $phone, ?string $ip = null): Registration
    {
        $key = 'registration-status:'.($ip ?? 'unknown');

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_MINUTE)) {
            throw new InvalidArgumentException(__('Terlalu banyak percobaan. Coba lagi dalam :value detik.', ['value' => RateLimiter::availableIn($key)]));
        }

        RateLimiter::hit($key, 60);

        return Registration::query()->with(['period', 'language'])
            ->where('code', Registration::normalizeCode($code))->where('phone', (string) Phone::normalize($phone))->first()
            ?? throw new InvalidArgumentException(__('Pendaftaran tidak ditemukan. Periksa lagi kode dan No. HP-nya.'));
    }
}
