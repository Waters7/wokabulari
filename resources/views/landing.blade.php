@use('App\Enums\RegistrationPhase')
@php
    $locale = app()->getLocale();
    $longDate = \App\Support\Locale::longDate(...);
    $glyphs = ['en' => 'A', 'zh' => '中', 'ja' => 'あ', 'de' => 'Ä', 'ko' => '한'];
    $words = \App\Support\LandingWords::all();
    // Letak kata saat 3D tidak tersedia; urutannya mengikuti LandingWords.
    $places = [
        'left-[30%] top-[42%] text-3xl', 'left-[58%] top-[47%] text-lg', 'left-[3%] top-[33%] text-xl', 'left-[66%] top-[31%] text-base opacity-80',
        'left-[40%] top-[18%] text-4xl opacity-80', 'left-[3%] top-[15%] text-lg opacity-65', 'left-[64%] top-[8%] text-base opacity-65', 'left-[26%] top-[2%] text-xl opacity-55',
    ];
    $quotes = \App\Support\Testimonials::all();
    [$open, $close] = $locale === 'ja' ? ['「', '」'] : ['“', '”'];
    // Ringkasan jadwal sesi Angkatan 1 (Oktober–Desember 2026).
    $journey = [
        [__('Akhir Oktober–7 November'), __('Dasar bahasa Mandarin'), __('Perkenalan diri, angka, waktu, dan rutinitas sehari-hari.')],
        [__('9–20 November'), __('Kosakata merawat lansia'), __('Membantu bergerak, kebersihan, pemeriksaan kesehatan, dan keadaan darurat.')],
        [__('23 November–1 Desember'), __('Percakapan sehari-hari dan di tempat kerja'), __('Makanan, belanja, transportasi, meminta izin, dan memahami instruksi kerja.')],
        [__('2–12 Desember'), __('Teori dan praktik merawat lansia'), __('Memandikan, mencuci rambut, mengganti alat tenun, dan keselamatan kerja.')],
        [__('11 Desember'), __('Uji kompetensi caregiver'), __('Sertifikasi dan wawancara.')],
        [__('15–16 Desember'), __('Praktik lapangan'), __('Melayani lansia di BPLU Senja Cerah, Paniki Bawah.')],
        [__('21 Desember'), __('Penutupan'), __('Peserta, pengajar, dan panitia menutup kelas bersama.')],
    ];
    $day = [
        [__('Pagi'), __('Absen dengan wajah dan lokasi dari HP.')],
        [__('Di kelas'), __('Masukkan kode sesi dari pengajar, lalu buka materinya.')],
        [__('Jam makan'), __('Tanda tangan di HP saat menerima makanan.')],
        [__('Sore'), __('Kerjakan quiz dan tugas, lalu ulangi kosakata hari ini.')],
        [__('Malam'), __('Absen asrama sebelum jam malam.')],
    ];
    // Pendaftaran kelas magang: keadaannya mengikuti tanggal yang diatur panitia.
    $phase = $period?->phase();
    $longDateTime = \App\Support\Locale::longDateTime(...);
    $registrationAnswer = match ($phase) {
        RegistrationPhase::Open => __('Sedang dibuka sampai :date. Isi formulirnya di bagian “Kelas bahasa untuk magang”.', ['date' => $longDateTime($period->closes_at)]),
        RegistrationPhase::Upcoming => __('Dibuka :opens sampai :closes. Formulirnya muncul di halaman ini.', ['opens' => $longDateTime($period->opens_at), 'closes' => $longDateTime($period->closes_at)]),
        RegistrationPhase::Closed => __('Pendaftaran terakhir ditutup :date. Tanggal berikutnya akan diumumkan di halaman ini.', ['date' => $longDate($period->closes_at)]),
        default => __('Tanggalnya belum ditentukan. Begitu ada, tanggal dan cara mendaftarnya tampil di halaman ini.'),
    };
    $faqs = [
        [__('Kapan pendaftaran kelas magang dibuka?'), $registrationAnswer],
        [__('Siapa yang bisa masuk ke Wokabulari?'), __('Peserta, pengajar, panitia, dan orang tua atau wali yang akunnya sudah dibuat. Masuk dengan nomor HP, email, atau NIS/NIP.')],
        [__('Bagaimana orang tua atau wali memantau anaknya?'), __('Daftar lewat tautan atau kode undangan dari panitia atau dari anak. Setelah itu kehadiran dan nilai anak bisa dilihat dari HP.')],
        [__('Apakah aplikasinya harus dipasang?'), __('Tidak harus. Wokabulari dibuka lewat browser. Kalau sering dipakai, tambahkan ke layar utama HP agar terbuka seperti aplikasi biasa.')],
    ];
    $sectionTitle = 'text-balance text-3xl font-extrabold leading-tight sm:text-4xl';
    $control = 'min-h-11 rounded-lg px-4 text-sm font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-woka';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
    <head>
        @include('partials.head', ['description' => __('Kelas bahasa SMK Go Global di Poltekkes Kemenkes Manado: info kelas yang berjalan dan pendaftaran kelas bahasa untuk magang.')])
        @foreach (\App\Support\Locale::landingOptions() as $code => $name)
            <link rel="alternate" hreflang="{{ $code }}" href="{{ route('home', ['lang' => $code]) }}">
        @endforeach
        @if (in_array($locale, ['ja', 'ko'], true))
            <x-cjk-fonts />
        @endif
    </head>
    <body class="min-h-svh overflow-x-clip bg-white text-hutan antialiased dark:bg-hutan-950 dark:text-santan">
        <div aria-hidden="true" class="h-1 bg-kemenkes-stripe"></div>

        <x-public-header route="home" />

        <main>
            <section class="mx-auto grid max-w-6xl items-center gap-4 px-5 pb-12 pt-8 sm:px-8 lg:grid-cols-[1fr_1.1fr] lg:gap-8 lg:pt-0">
                <div>
                    {{-- Tagline merek, sengaja tidak diterjemahkan (DECISIONS #99). --}}
                    <h1 lang="id" class="text-[2.35rem] font-extrabold leading-[1.05] tracking-tight sm:text-6xl"><span class="block">Kaya Kosakata,</span> <span class="block">Torang Go Global!</span></h1>
                    @if ($locale !== 'id')
                        <p class="mt-3 text-lg font-semibold text-woka dark:text-woka-light">{{ __('Kaya kosakata, kita go global bersama.') }}</p>
                    @endif
                    <p class="mt-5 max-w-[34rem] text-lg leading-relaxed text-hutan/80 dark:text-santan/80">
                        {{ __('Kelas bahasa SMK Go Global di Poltekkes Kemenkes Manado. Peserta belajar bahasa dan keterampilan merawat, lalu mencatat semuanya di aplikasi Wokabulari.') }}
                    </p>
                    <div class="mt-7 flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-6">
                        <a href="{{ route('login') }}" class="inline-flex min-h-12 items-center justify-center whitespace-nowrap rounded-lg bg-woka px-7 text-base font-bold text-white hover:bg-woka-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-woka">
                            {{ __('Masuk ke Wokabulari') }}
                        </a>
                        <a href="#magang" class="inline-flex min-h-12 items-center justify-center whitespace-nowrap font-bold text-woka underline decoration-2 underline-offset-4 hover:text-woka-700 dark:text-woka-light">
                            {{ __('Info pendaftaran kelas magang') }}
                        </a>
                    </div>
                </div>

                {{-- Belanga 3D (resources/js/landing.js). Tanpa WebGL atau JavaScript: gambar logo dan kata biasa. --}}
                <div data-landing-pot data-state="fallback" class="landing-pot">
                    <div class="relative mx-auto h-100 w-full max-w-xl sm:h-120 lg:h-132">
                        <div data-landing="canvas" class="landing-pot-canvas absolute inset-0"></div>
                        <div aria-hidden="true" class="landing-pot-still absolute inset-x-0 bottom-0 top-6 mx-auto max-w-md">
                            @foreach ($places as $i => $place)
                                <div class="landing-pot-word absolute {{ $place }}">
                                    <div class="steam-word font-display font-extrabold leading-tight" style="--delay: {{ $i * 0.12 }}s" lang="{{ $words[$i]['lang'] }}">
                                        {{ $words[$i]['text'] }}
                                        @if ($words[$i]['reading'])
                                            <span class="block font-sans text-xs font-medium">{{ $words[$i]['reading'] }}</span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                            <img src="{{ asset('images/brand/logo-mark.svg') }}" alt="" class="absolute bottom-0 left-1/2 w-44 -translate-x-1/2 sm:w-56 dark:hidden">
                            <img src="{{ asset('images/brand/logo-mark-dark.svg') }}" alt="" class="absolute bottom-0 left-1/2 hidden w-44 -translate-x-1/2 sm:w-56 dark:block">
                        </div>
                    </div>

                    <div class="landing-pot-controls mx-auto mt-1 flex max-w-xl flex-col items-center gap-1.5">
                        <div aria-live="polite" class="grid min-h-14 place-items-center text-center">
                            <p data-landing="hint" data-fallback="{{ __('Tekan “Kata berikutnya” untuk melihat arti satu kata.') }}" class="text-hutan/75 dark:text-santan/75">{{ __('Ketuk satu kata untuk melihat artinya.') }}</p>
                            <div data-landing="card" hidden>
                                <p class="leading-tight"><strong data-landing="word" class="font-display text-xl"></strong> <span data-landing="reading"></span></p>
                                <p class="mt-0.5"><span data-landing="meaning" class="font-bold text-woka dark:text-woka-light"></span> <span class="text-sm text-hutan/70 dark:text-santan/70">(<span data-landing="language"></span>)</span></p>
                            </div>
                        </div>
                        <div class="flex flex-wrap justify-center gap-2">
                            <button type="button" data-landing="next" class="{{ $control }} bg-santan-200 text-hutan hover:bg-woka-100 dark:bg-hutan-800 dark:text-santan">{{ __('Kata berikutnya') }}</button>
                            <button type="button" data-landing="speak" hidden class="{{ $control }} bg-santan-200 text-hutan hover:bg-woka-100 dark:bg-hutan-800 dark:text-santan">{{ __('Dengar') }}</button>
                            <button type="button" data-landing="pause" hidden data-pause="{{ __('Hentikan gerakan') }}" data-play="{{ __('Gerakkan lagi') }}" class="{{ $control }} text-hutan/75 hover:text-hutan dark:text-santan/75"></button>
                        </div>
                    </div>
                    <script type="application/json" data-words>@json($words)</script>
                </div>
                {{-- Sembunyikan kata biasa sejak awal bila 3D akan dimuat, supaya tidak tampil dua kali. --}}
                <script>document.querySelector('[data-landing-pot]').dataset.state = 'pending'</script>
            </section>

            <section aria-labelledby="kelas" class="bg-santan dark:bg-hutan-900" data-test="landing-classes">
                <div class="mx-auto max-w-6xl px-5 py-14 sm:px-8 lg:py-20">
                    <h2 id="kelas" class="{{ $sectionTitle }}">{{ $hasCurrent ? __('Kelas yang sedang berjalan') : __('Belum ada kelas yang berjalan') }}</h2>
                    @unless ($hasCurrent)
                        <p class="mt-3 max-w-[38rem] text-lg leading-relaxed text-hutan/80 dark:text-santan/80">
                            {{ __('Kelas berikutnya akan tampil di halaman ini.') }}
                            @if ($classrooms->isNotEmpty())
                                {{ __('Ini kelas yang terakhir selesai.') }}
                            @endif
                        </p>
                    @endunless

                    @foreach ($classrooms as $classroom)
                        @php
                            $batch = $classroom->batch;
                            $started = $batch->start_date->lte(today());
                        @endphp
                        <article class="mt-8 grid gap-5 sm:grid-cols-[7rem_1fr] sm:gap-8">
                            {{-- Aksara bahasa dalam balon, seperti di logo. --}}
                            <div aria-hidden="true" class="class-bubble grid size-24 place-items-center font-display text-5xl font-extrabold sm:size-28 sm:text-6xl" lang="{{ $classroom->language->code }}">
                                {{ $glyphs[$classroom->language->code] ?? mb_substr($classroom->language->name, 0, 1) }}
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-2xl font-bold leading-tight">{{ __('Kelas Bahasa :language', ['language' => __($classroom->language->name)]) }}</h3>
                                <p class="mt-1 text-hutan/80 dark:text-santan/80">
                                    @if (! $hasCurrent)
                                        {{ __('Selesai pada :date.', ['date' => $longDate($batch->end_date)]) }}
                                    @elseif ($started)
                                        {{ __('Sedang berjalan sampai :date.', ['date' => $longDate($batch->end_date)]) }}
                                    @else
                                        {{ __('Dimulai :date.', ['date' => $longDate($batch->start_date)]) }}
                                    @endif
                                </p>
                                <dl class="mt-5 grid grid-cols-2 gap-x-6 gap-y-4 sm:flex sm:flex-wrap sm:gap-x-10">
                                    @if ($classroom->level)
                                        <div><dt class="text-sm text-hutan/70 dark:text-santan/70">{{ __('Tingkat') }}</dt><dd class="text-lg font-bold">{{ __($classroom->level) }}</dd></div>
                                    @endif
                                    <div><dt class="text-sm text-hutan/70 dark:text-santan/70">{{ __('Mulai') }}</dt><dd class="text-lg font-bold">{{ $longDate($batch->start_date) }}</dd></div>
                                    <div><dt class="text-sm text-hutan/70 dark:text-santan/70">{{ __('Peserta') }}</dt><dd class="text-lg font-bold tabular-nums">{{ angka($classroom->participants_count) }}</dd></div>
                                    @if ($started)
                                        <div><dt class="text-sm text-hutan/70 dark:text-santan/70">{{ __('Hari belajar') }}</dt><dd class="text-lg font-bold tabular-nums">{{ angka((int) $classroom->study_days_count) }}</dd></div>
                                        <div><dt class="text-sm text-hutan/70 dark:text-santan/70">{{ __('Sesi belajar selesai') }}</dt><dd class="text-lg font-bold tabular-nums">{{ angka($classroom->completed_sessions_count) }}</dd></div>
                                    @endif
                                </dl>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>

            <section aria-labelledby="perjalanan" data-test="landing-journey">
                <div class="mx-auto grid max-w-6xl gap-8 px-5 py-14 sm:px-8 lg:grid-cols-[1fr_1.35fr] lg:gap-16 lg:py-20">
                    <div class="lg:sticky lg:top-10 lg:self-start">
                        <h2 id="perjalanan" class="{{ $sectionTitle }}">{{ __('Yang dipelajari Angkatan 1') }}</h2>
                        <p class="mt-4 max-w-[30rem] text-lg leading-relaxed text-hutan/80 dark:text-santan/80">
                            {{ __('Dua bulan di tahun 2026, dari perkenalan diri dalam bahasa Mandarin sampai melayani lansia secara langsung.') }}
                        </p>
                    </div>
                    <ol class="journey">
                        @foreach ($journey as [$when, $title, $detail])
                            <li class="journey-step">
                                <p class="text-sm font-bold text-woka dark:text-woka-light">{{ $when }}</p>
                                <h3 class="mt-0.5 text-xl font-bold leading-snug">{{ $title }}</h3>
                                <p class="mt-1 max-w-[34rem] leading-relaxed text-hutan/80 dark:text-santan/80">{{ $detail }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            <section aria-labelledby="sehari" class="bg-limau text-hutan" data-test="landing-day">
                <div class="mx-auto max-w-6xl px-5 py-14 sm:px-8 lg:py-20">
                    <h2 id="sehari" class="{{ $sectionTitle }}">{{ __('Sehari bersama Wokabulari') }}</h2>
                    <p class="mt-3 max-w-[38rem] text-lg leading-relaxed">{{ __('Semua kegiatan peserta dicatat dari HP, dan orang tua atau wali bisa ikut memantau.') }}</p>
                    <ol class="mt-8 grid gap-x-6 gap-y-5 md:grid-cols-5">
                        @foreach ($day as [$when, $what])
                            <li class="grid grid-cols-[6.5rem_1fr] gap-x-3 border-t-4 border-hutan pt-3 md:block">
                                <h3 class="text-xl font-extrabold leading-tight">{{ $when }}</h3>
                                <p class="leading-relaxed md:mt-2">{{ $what }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            <section id="magang" aria-labelledby="magang-judul" class="scroll-mt-4 bg-hutan text-white" data-test="landing-internship">
                <div class="mx-auto grid max-w-6xl gap-8 px-5 py-14 sm:px-8 lg:grid-cols-[1.15fr_1fr] lg:gap-12 lg:py-20">
                    <div>
                        <h2 id="magang-judul" class="{{ $sectionTitle }}">{{ __('Kelas bahasa untuk magang') }}</h2>
                        <p class="mt-4 max-w-[34rem] text-pretty text-lg leading-relaxed text-white/85">
                            {{ $phase === RegistrationPhase::Open ? __('Isi formulir pendaftaran dari HP, lalu simpan kode pendaftarannya untuk melihat hasil seleksi.') : __('Calon peserta magang nanti mendaftar kelas bahasa di halaman ini.') }}
                        </p>
                        @if ($phase)
                            <h3 class="mt-7 text-lg font-bold">{{ __('Kelas yang bisa dipilih') }}</h3>
                            <ul class="mt-2 flex flex-wrap gap-2">
                                @foreach ($period->languages as $language)
                                    <li class="rounded-md bg-white/12 px-3 py-1.5 font-semibold">{{ $language->label() }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <div class="lg:pt-2">
                        <p id="magang-status" class="inline-block rounded-md bg-limau px-3 py-1.5 font-bold text-hutan">
                            {{ match ($phase) {
                                RegistrationPhase::Open => __('Pendaftaran dibuka'),
                                RegistrationPhase::Closed => __('Pendaftaran sudah ditutup'),
                                default => __('Pendaftaran belum dibuka'),
                            } }}
                        </p>
                        <p class="mt-4 max-w-[30rem] leading-relaxed text-white/85">
                            {{ match ($phase) {
                                RegistrationPhase::Open => __('Terakhir :date.', ['date' => $longDateTime($period->closes_at)]),
                                RegistrationPhase::Upcoming => __('Dibuka :opens sampai :closes.', ['opens' => $longDateTime($period->opens_at), 'closes' => $longDateTime($period->closes_at)]),
                                RegistrationPhase::Closed => __('Ditutup :date. Tanggal pendaftaran berikutnya akan diumumkan di halaman ini.', ['date' => $longDate($period->closes_at)]),
                                default => __('Tanggal pembukaan pendaftaran akan diumumkan di halaman ini.'),
                            } }}
                        </p>
                        <div class="mt-6 flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-6">
                            @if ($phase === RegistrationPhase::Open)
                                <a href="{{ route('registration.create') }}" class="inline-flex min-h-12 items-center justify-center rounded-lg bg-white px-7 font-bold text-hutan hover:bg-santan-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">{{ __('Daftar kelas magang') }}</a>
                            @elseif ($phase !== RegistrationPhase::Closed)
                                <button type="button" disabled aria-describedby="magang-status" class="inline-flex min-h-12 w-full cursor-not-allowed items-center justify-center rounded-lg border-2 border-dashed border-white/45 px-7 font-bold text-white/75 sm:w-auto">
                                    {{ __('Daftar kelas magang') }}
                                </button>
                            @endif
                            @if (in_array($phase, [RegistrationPhase::Open, RegistrationPhase::Closed], true))
                                <a href="{{ route('registration.status') }}" class="inline-flex min-h-12 items-center justify-center font-bold underline decoration-2 underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">{{ __('Cek status pendaftaran') }}</a>
                            @endif
                        </div>
                    </div>
                </div>
            </section>

            <section aria-labelledby="cerita" data-test="landing-testimonials">
                <div class="mx-auto max-w-6xl px-5 py-14 sm:px-8 lg:py-20">
                    <h2 id="cerita" class="{{ $sectionTitle }}">{{ __('Kata peserta Angkatan 1') }}</h2>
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

            <section aria-labelledby="tanya" class="bg-santan dark:bg-hutan-900" data-test="landing-faq">
                <div class="mx-auto grid max-w-6xl gap-6 px-5 py-14 sm:px-8 lg:grid-cols-[1fr_1.35fr] lg:gap-16 lg:py-20">
                    <h2 id="tanya" class="{{ $sectionTitle }}">{{ __('Yang sering ditanyakan') }}</h2>
                    <div class="divide-y divide-woka-200 border-y border-woka-200 dark:divide-hutan-800 dark:border-hutan-800">
                        @foreach ($faqs as [$question, $answer])
                            <details class="faq group" @if ($loop->first) open @endif>
                                <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 py-3 text-lg font-bold leading-snug focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-woka">
                                    {{ $question }}
                                    <flux:icon.chevron-down class="size-5 shrink-0 text-woka transition-transform group-open:rotate-180 motion-reduce:transition-none dark:text-woka-light" />
                                </summary>
                                <p class="max-w-[38rem] pb-5 leading-relaxed text-hutan/80 dark:text-santan/80">{{ $answer }}</p>
                            </details>
                        @endforeach
                    </div>
                </div>
            </section>

            <section aria-labelledby="mitra" data-test="landing-partners">
                <div class="mx-auto flex max-w-6xl flex-col gap-6 px-5 py-14 sm:px-8 md:flex-row md:items-center md:justify-between">
                    <div>
                        <h2 id="mitra" class="{{ $sectionTitle }}">{{ __('Mitra program') }}</h2>
                        <p class="mt-3 max-w-[30rem] leading-relaxed text-hutan/80 dark:text-santan/80">{{ __('BP3MI Sulawesi Utara — Kementerian Pelindungan Pekerja Migran Indonesia') }}</p>
                    </div>
                    <div class="w-fit dark:rounded-xl dark:bg-white dark:p-4">
                        <img src="{{ asset('images/logos/bp3mi.png') }}" alt="{{ __('BP3MI Sulawesi Utara') }}" width="455" height="157" loading="lazy" class="h-auto w-64 sm:w-80">
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-woka-100 px-5 py-8 dark:border-hutan-800">
            <p class="text-center text-sm leading-relaxed text-hutan/70 dark:text-santan/70">
                © {{ \App\Support\Haki::STATEMENT['tahun'] }} Poltekkes Kemenkes Manado
            </p>
        </footer>
    </body>
</html>
