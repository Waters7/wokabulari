<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\Locale;
use Illuminate\Auth\Events\Login;

/**
 * Bahasa yang dipilih tamu di halaman masuk ikut disimpan ke akun saat login,
 * supaya pilihan terakhir pengguna tidak tertimpa pilihan lama di akun.
 */
class ApplyGuestLocale
{
    public function handle(Login $event): void
    {
        $user = $event->user;
        if (! $user instanceof User || ! request()->hasSession()) {
            return;
        }

        $locale = request()->session()->get('locale');
        if (is_string($locale) && Locale::isSupported($locale) && $user->locale !== $locale) {
            $user->forceFill(['locale' => $locale])->saveQuietly();
        }
    }
}
