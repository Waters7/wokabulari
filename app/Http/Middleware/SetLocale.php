<?php

namespace App\Http\Middleware;

use App\Support\Locale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bahasa antarmuka: pilihan akun → pilihan sesi (tamu) → bawaan aplikasi.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $fromSession = $request->hasSession() ? $request->session()->get('locale') : null;
        Locale::apply($request->user()->locale ?? Locale::forApp($fromSession));

        return $next($request);
    }
}
