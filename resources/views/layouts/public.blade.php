{{-- Halaman umum selain halaman depan (formulir pendaftaran, cek status): kepala dan bahasa yang sama. --}}
@props(['title' => null])
@php($route = request()->route()?->getName() ?? 'home')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
    <head>
        @include('partials.head')
        @if (in_array(app()->getLocale(), ['ja', 'ko'], true))
            <x-cjk-fonts />
        @endif
    </head>
    <body class="min-h-svh overflow-x-clip bg-white text-hutan antialiased dark:bg-hutan-950 dark:text-santan">
        <div aria-hidden="true" class="h-1 bg-kemenkes-stripe"></div>

        <x-public-header :$route />

        <main class="mx-auto max-w-6xl px-5 pb-16 pt-9 sm:px-8 lg:pb-24 lg:pt-14">
            {{ $slot }}
        </main>

        <footer class="border-t border-woka-100 px-5 py-8 dark:border-hutan-800">
            <p class="text-center text-sm leading-relaxed text-hutan/70 dark:text-santan/70">
                © {{ \App\Support\Haki::STATEMENT['tahun'] }} Poltekkes Kemenkes Manado
            </p>
        </footer>

        @fluxScripts
    </body>
</html>
