{{-- Kepala halaman umum: logo penyelenggara, logo Wokabulari, dan pilihan bahasa untuk rute yang sama. --}}
@props(['route' => 'home'])

@php($locale = app()->getLocale())

<header class="mx-auto grid max-w-6xl grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-4 px-5 pt-4 sm:px-8 lg:grid-cols-[1fr_auto_1fr] lg:pt-5">
    <div class="col-span-2 flex w-fit items-center gap-3 lg:col-span-1 lg:gap-4 dark:rounded-lg dark:bg-white dark:px-3 dark:py-2" data-test="landing-organizer">
        <img src="{{ asset('images/logos/poltekkes.png') }}" alt="{{ __('Kemenkes Poltekkes Manado') }}" width="720" height="196" class="h-8 w-auto lg:h-10">
        <span aria-hidden="true" class="h-8 w-px bg-woka-200 lg:h-10"></span>
        <img src="{{ asset('images/logos/bergerak-inovatif-berdampak.webp') }}" alt="{{ __('Bergerak, Inovatif, Berdampak. Menuju Keunggulan Asia Pasifik 2039') }}" width="840" height="261" class="h-9 w-auto lg:h-12">
    </div>
    <a href="{{ route('home') }}" aria-label="{{ __('Wokabulari — beranda') }}">
        <img src="{{ asset('images/brand/logo-horizontal.svg') }}" alt="" class="h-auto w-full max-w-32 lg:max-w-44 dark:hidden">
        <img src="{{ asset('images/brand/logo-horizontal-dark.svg') }}" alt="" class="hidden h-auto w-full max-w-32 lg:max-w-44 dark:block">
    </a>
    <nav aria-label="{{ __('Pilih bahasa') }}" class="flex justify-self-end rounded-lg bg-santan-200 p-1 dark:bg-hutan-800" data-test="landing-languages">
        @foreach (\App\Support\Locale::landingOptions() as $code => $name)
            <a href="{{ route($route, ['lang' => $code]) }}" lang="{{ $code }}" hreflang="{{ $code }}" aria-label="{{ $name }}"
               @if ($locale === $code) aria-current="true" @endif
               @class([
                   'grid min-h-11 min-w-11 place-items-center rounded-md px-1.5 text-sm font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-woka sm:px-3',
                   'bg-woka text-white' => $locale === $code,
                   'text-hutan/75 hover:text-hutan dark:text-santan/75 dark:hover:text-santan' => $locale !== $code,
               ])>
                @if (in_array($code, ['ja', 'ko'], true))
                    {{ $name }}
                @else
                    <span class="sm:hidden">{{ strtoupper($code) }}</span><span class="hidden sm:inline">{{ $name }}</span>
                @endif
            </a>
        @endforeach
    </nav>
</header>
