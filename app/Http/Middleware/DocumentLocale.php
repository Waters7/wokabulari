<?php

namespace App\Http\Middleware;

use App\Support\Locale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dokumen resmi (PDF/Excel/cetak) selalu berbahasa Indonesia, apa pun bahasa antarmuka pengguna.
 */
class DocumentLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        Locale::apply('id');

        return $next($request);
    }
}
