@php
    $locale = app()->getLocale();
    // Kata yang "menguap" dari belanga, sama dengan bahasa di logo. [kata, bahasa, cara baca, posisi & ukuran, tunda animasi]
    $words = [
        ['你好', 'zh', 'nǐ hǎo', 'left-[30%] top-[38%] text-3xl sm:text-4xl', '0s'],
        ['Thank you', 'en', null, 'left-[57%] top-[42%] text-lg sm:text-xl', '.12s'],
        ['ありがとう', 'ja', 'arigatō', 'left-[4%] top-[29%] text-xl sm:text-2xl', '.24s'],
        ['Guten Tag', 'de', null, 'left-[66%] top-[25%] text-base sm:text-lg opacity-80', '.36s'],
        ['加油', 'zh', 'jiāyóu', 'left-[40%] top-[14%] text-4xl sm:text-5xl opacity-80', '.48s'],
        ['Good morning', 'en', null, 'left-[4%] top-[12%] text-sm sm:text-base opacity-65', '.6s'],
        ['こんにちは', 'ja', 'konnichiwa', 'left-[62%] top-[4%] text-base sm:text-lg opacity-65', '.72s'],
        ['Danke', 'de', null, 'left-[30%] top-[2%] text-sm sm:text-base opacity-55', '.84s'],
    ];
    $glyphs = ['en' => 'A', 'zh' => '中', 'ja' => 'あ', 'de' => 'Ä'];
    $longDate = fn ($date) => $locale === 'ja' ? $date->locale('ja')->isoFormat('LL') : tanggal($date, 'j F Y');
    $quotes = \App\Support\Testimonials::all();
    [$open, $close] = $locale === 'ja' ? ['「', '」'] : ['“', '”'];
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
    <head>
        @include('partials.head', ['description' => __('Kelas bahasa SMK Go Global di Poltekkes Kemenkes Manado: info kelas yang berjalan dan pendaftaran kelas bahasa untuk magang.')])
        @foreach (\App\Support\Locale::landingOptions() as $code => $name)
            <link rel="alternate" hreflang="{{ $code }}" href="{{ route('home', ['lang' => $code]) }}">
        @endforeach
        @if ($locale === 'ja')
            <x-cjk-fonts />
        @endif
    </head>
    <body class="min-h-svh bg-white text-hutan antialiased dark:bg-hutan-950 dark:text-santan">
        <div aria-hidden="true" class="h-1 bg-kemenkes-stripe"></div>

        <header class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-5 py-4 sm:px-8">
            <a href="{{ route('home') }}" aria-label="{{ __('Wokabulari — beranda') }}">
                <img src="{{ asset('images/brand/logo-horizontal.svg') }}" alt="" class="h-auto w-32 sm:w-40 dark:hidden">
                <img src="{{ asset('images/brand/logo-horizontal-dark.svg') }}" alt="" class="hidden h-auto w-32 sm:w-40 dark:block">
            </a>
            <nav aria-label="{{ __('Pilih bahasa') }}" class="flex rounded-lg bg-santan-200 p-1 dark:bg-hutan-800" data-test="landing-languages">
                @foreach (\App\Support\Locale::landingOptions() as $code => $name)
                    <a href="{{ route('home', ['lang' => $code]) }}" lang="{{ $code }}" hreflang="{{ $code }}" aria-label="{{ $name }}"
                       @if ($locale === $code) aria-current="true" @endif
                       @class([
                           'grid min-h-11 min-w-11 place-items-center rounded-md px-2 text-sm font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-woka sm:px-3',
                           'bg-woka text-white' => $locale === $code,
                           'text-hutan/75 hover:text-hutan dark:text-santan/75 dark:hover:text-santan' => $locale !== $code,
                       ])>
                        @if ($code === 'ja')
                            {{ $name }}
                        @else
                            <span class="sm:hidden">{{ strtoupper($code) }}</span><span class="hidden sm:inline">{{ $name }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>
        </header>

        <main>
            <section class="mx-auto grid max-w-6xl items-center gap-6 px-5 pb-14 pt-6 sm:px-8 lg:grid-cols-[1.15fr_1fr] lg:gap-12 lg:pb-20 lg:pt-10">
                <div>
                    {{-- Tagline merek, sengaja tidak diterjemahkan (DECISIONS #99). --}}
                    <h1 lang="id" class="text-[2.35rem] font-extrabold leading-[1.05] tracking-tight sm:text-6xl"><span class="block">Kaya Kosakata,</span> <span class="block">Torang Go Global!</span></h1>
                    @if ($locale !== 'id')
                        <p class="mt-3 text-lg font-semibold text-woka dark:text-woka-light">{{ __('Kaya kosakata, kita go global bersama.') }}</p>
                    @endif
                    <p class="mt-5 max-w-[34rem] text-lg leading-relaxed text-hutan/80 dark:text-santan/80">
                        {{ __('Wokabulari adalah aplikasi kelas bahasa SMK Go Global di Poltekkes Kemenkes Manado. Di sini peserta absen, belajar kosakata, mengerjakan quiz, dan melihat nilainya.') }}
                    </p>
                    <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-6">
                        <a href="{{ route('login') }}" class="inline-flex min-h-12 items-center justify-center whitespace-nowrap rounded-lg bg-woka px-7 text-base font-bold text-white hover:bg-woka-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-woka">
                            {{ __('Masuk ke Wokabulari') }}
                        </a>
                        <a href="#magang" class="inline-flex min-h-12 items-center justify-center whitespace-nowrap font-bold text-woka underline decoration-2 underline-offset-4 hover:text-woka-700 dark:text-woka-light">
                            {{ __('Info pendaftaran kelas magang') }}
                        </a>
                    </div>
                </div>

                <div aria-hidden="true" class="relative mx-auto h-88 w-full max-w-md sm:h-112">
                    @foreach ($words as [$word, $lang, $reading, $place, $delay])
                        <div class="absolute {{ $place }}">
                            <div class="steam-word font-display font-extrabold leading-tight" style="--delay: {{ $delay }}" lang="{{ $lang }}">
                                {{ $word }}
                                @if ($reading)
                                    <span class="block font-sans text-xs font-medium sm:text-sm">{{ $reading }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                    <img src="{{ asset('images/brand/logo-mark.svg') }}" alt="" class="absolute bottom-0 left-1/2 w-40 -translate-x-1/2 sm:w-52 dark:hidden">
                    <img src="{{ asset('images/brand/logo-mark-dark.svg') }}" alt="" class="absolute bottom-0 left-1/2 hidden w-40 -translate-x-1/2 sm:w-52 dark:block">
                </div>
            </section>

            <section aria-labelledby="kelas" class="bg-santan dark:bg-hutan-900" data-test="landing-classes">
                <div class="mx-auto max-w-6xl px-5 py-14 sm:px-8 lg:py-20">
                    <h2 id="kelas" class="text-balance text-3xl font-extrabold leading-tight sm:text-4xl">{{ __('Kelas yang sedang berjalan') }}</h2>

                    @forelse ($classrooms as $classroom)
                        @php $running = $classroom->batch->isRunning(); @endphp
                        <article class="mt-8 grid gap-5 sm:grid-cols-[7rem_1fr] sm:gap-8">
                            {{-- Aksara bahasa dalam balon, seperti di logo. --}}
                            <div aria-hidden="true" class="class-bubble grid size-24 place-items-center font-display text-5xl font-extrabold sm:size-28 sm:text-6xl" lang="{{ $classroom->language->code }}">
                                {{ $glyphs[$classroom->language->code] ?? mb_substr($classroom->language->name, 0, 1) }}
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-2xl font-bold leading-tight">{{ __('Kelas Bahasa :language', ['language' => __($classroom->language->name)]) }}</h3>
                                <p class="mt-1 text-hutan/80 dark:text-santan/80">
                                    {{ $running ? __('Sedang berjalan sampai :date.', ['date' => $longDate($classroom->batch->end_date)]) : __('Dimulai :date.', ['date' => $longDate($classroom->batch->start_date)]) }}
                                </p>
                                <dl class="mt-5 flex flex-wrap gap-x-10 gap-y-4">
                                    @if ($classroom->level)
                                        <div><dt class="text-sm text-hutan/70 dark:text-santan/70">{{ __('Tingkat') }}</dt><dd class="text-lg font-bold">{{ __($classroom->level) }}</dd></div>
                                    @endif
                                    <div><dt class="text-sm text-hutan/70 dark:text-santan/70">{{ __('Mulai') }}</dt><dd class="text-lg font-bold">{{ $longDate($classroom->batch->start_date) }}</dd></div>
                                    <div><dt class="text-sm text-hutan/70 dark:text-santan/70">{{ __('Peserta') }}</dt><dd class="text-lg font-bold tabular-nums">{{ angka($classroom->participants_count) }}</dd></div>
                                    @if ($running)
                                        <div><dt class="text-sm text-hutan/70 dark:text-santan/70">{{ __('Sesi belajar selesai') }}</dt><dd class="text-lg font-bold tabular-nums">{{ angka($classroom->completed_sessions_count) }}</dd></div>
                                    @endif
                                </dl>
                            </div>
                        </article>
                    @empty
                        <p class="mt-4 max-w-[38rem] text-lg leading-relaxed text-hutan/80 dark:text-santan/80">
                            {{ __('Belum ada kelas yang berjalan. Kelas berikutnya akan tampil di halaman ini.') }}
                            @if ($lastFinished)
                                {{ __('Kelas terakhir, Bahasa :language, selesai pada :date.', ['language' => __($lastFinished->language->name), 'date' => $longDate($lastFinished->batch->end_date)]) }}
                            @endif
                        </p>
                    @endforelse
                </div>
            </section>

            <section id="magang" aria-labelledby="magang-judul" class="scroll-mt-4 bg-hutan text-white" data-test="landing-internship">
                <div class="mx-auto grid max-w-6xl gap-8 px-5 py-14 sm:px-8 lg:grid-cols-[1.15fr_1fr] lg:gap-12 lg:py-20">
                    <div>
                        <h2 id="magang-judul" class="text-balance text-3xl font-extrabold leading-tight sm:text-4xl">{{ __('Kelas bahasa untuk magang') }}</h2>
                        <p class="mt-4 max-w-[34rem] text-pretty text-lg leading-relaxed text-white/85">
                            {{ __('Calon peserta magang nanti mendaftar kelas bahasa di halaman ini.') }}
                        </p>
                    </div>
                    <div class="lg:pt-2">
                        <p id="magang-status" class="inline-block rounded-md bg-limau px-3 py-1.5 font-bold text-hutan">{{ __('Pendaftaran belum dibuka') }}</p>
                        <p class="mt-4 max-w-[30rem] leading-relaxed text-white/85">{{ __('Tanggal pembukaan pendaftaran akan diumumkan di halaman ini.') }}</p>
                        <button type="button" disabled aria-describedby="magang-status" class="mt-6 inline-flex min-h-12 w-full cursor-not-allowed items-center justify-center rounded-lg border-2 border-dashed border-white/45 px-7 font-bold text-white/75 sm:w-auto">
                            {{ __('Daftar kelas magang') }}
                        </button>
                    </div>
                </div>
            </section>

            <section aria-labelledby="cerita" data-test="landing-testimonials">
                <div class="mx-auto max-w-6xl px-5 py-14 sm:px-8 lg:py-20">
                    <h2 id="cerita" class="text-balance text-3xl font-extrabold leading-tight sm:text-4xl">{{ __('Kata peserta Angkatan 1') }}</h2>
                    <div class="mt-8 grid gap-10 lg:grid-cols-[1.15fr_1fr] lg:gap-16">
                        <blockquote class="text-pretty font-display text-[1.65rem] font-bold leading-snug text-woka sm:text-4xl sm:leading-snug dark:text-woka-light">{{ $open.$quotes[0].$close }}</blockquote>
                        <ul class="divide-y divide-woka-200 dark:divide-hutan-800">
                            @foreach (array_slice($quotes, 1) as $quote)
                                <li class="py-5 first:pt-0 last:pb-0"><blockquote class="text-pretty text-lg leading-relaxed">{{ $open.$quote.$close }}</blockquote></li>
                            @endforeach
                        </ul>
                    </div>
                    <p class="mt-8 max-w-[38rem] text-sm leading-relaxed text-hutan/70 dark:text-santan/70">
                        {{ __('Dikutip dari survei penutupan Desember 2026. Survei ini anonim, jadi nama penulis tidak dicantumkan. Ejaan dirapikan.') }}
                    </p>
                </div>
            </section>
        </main>

        <footer class="border-t border-woka-100 px-5 py-10 dark:border-hutan-800">
            <x-partner-logos minimal />
            <p class="mt-6 text-center text-xs leading-relaxed text-hutan/70 dark:text-santan/70">
                © {{ \App\Support\Haki::STATEMENT['tahun'] }} Poltekkes Kemenkes Manado
            </p>
        </footer>
    </body>
</html>
