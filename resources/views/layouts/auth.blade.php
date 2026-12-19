@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    {{-- Tampilan minimalis: satu kolom di tengah, latar putih, aksen Kemenkes hanya pada garis atas & tombol. --}}
    <body class="min-h-svh bg-white text-hutan antialiased dark:bg-hutan-950 dark:text-santan">
        <div aria-hidden="true" class="fixed inset-x-0 top-0 z-50 h-1 bg-kemenkes-stripe"></div>

        <x-offline-banner class="fixed inset-x-3 top-3 z-50 mx-auto max-w-sm" />

        <main class="flex min-h-svh flex-col items-center px-5 pb-8 pt-12 sm:pt-20">
            <div class="flex w-full max-w-sm flex-1 flex-col">
                <a href="{{ route('home') }}" class="mb-10 block self-start" aria-label="{{ __('Wokabulari — beranda') }}">
                    <img src="{{ asset('images/brand/logo-horizontal.svg') }}" alt="{{ __('Wokabulari') }}" class="h-auto w-40 dark:hidden">
                    <img src="{{ asset('images/brand/logo-horizontal-dark.svg') }}" alt="{{ __('Wokabulari') }}" class="hidden h-auto w-40 dark:block">
                </a>

                <div class="flex-1">
                    {{ $slot }}
                </div>

                <footer class="mt-14 space-y-5">
                    <x-locale-switcher />
                    <x-partner-logos minimal />
                    <p class="text-center text-[11px] leading-relaxed text-hutan/45 dark:text-santan/40">
                        <span class="font-semibold">{{ __('Wokabulari versi :value', ['value' => config('wokabulari.version')]) }}</span>
                        {{ __('· © :value Poltekkes Kemenkes Manado', ['value' => \App\Support\Haki::STATEMENT['tahun']]) }}<br>
                        <span data-test="haki">{{ __('Hak cipta dilindungi · Sidik HaKI :value', ['value' => \App\Support\Haki::fingerprint()]) }}</span>
                    </p>
                </footer>
            </div>
        </main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
