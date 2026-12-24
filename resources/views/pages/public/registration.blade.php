<?php

use App\Actions\Registrations\SubmitRegistration;
use App\Enums\Gender;
use App\Enums\GuardianRelationship;
use App\Enums\LanguageExperience;
use App\Http\Requests\RegistrationRequest;
use App\Models\Registration;
use App\Models\RegistrationPeriod;
use App\Support\Locale;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Formulir pendaftaran kelas magang (tanpa login). Isinya mengikuti periode yang diatur panitia.
 */
new #[Layout('layouts::public')] #[Title('Daftar kelas magang')] class extends Component {
    use WithFileUploads {
        _startUpload as private beginUpload;
    }

    public string $language_id = '';

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $gender = '';

    public string $birth_date = '';

    public string $school_name = '';

    public string $major = '';

    public string $language_level = '';

    public string $motivation = '';

    public string $guardian_name = '';

    public string $guardian_relationship = '';

    public string $guardian_phone = '';

    public bool $guardian_consent = false;

    public bool $consent = false;

    /** @var array<string, mixed> */
    public array $files = [];

    /** @var array{code: string, name: string}|null */
    public ?array $done = null;

    /** Setiap permintaan, termasuk saat formulir dikirim, memakai bahasa pilihan di halaman depan. */
    public function boot(): void
    {
        Locale::applyPublic(request());
    }

    public function mount(): void
    {
        $period = $this->period();

        if ($period?->languages->count() === 1) {
            $this->language_id = (string) $period->languages->first()->id;
        }
    }

    protected function period(): ?RegistrationPeriod
    {
        return once(fn () => RegistrationPeriod::forPublic());
    }

    /** Unggahan tamu hanya diterima untuk dokumen yang diminta selama pendaftaran dibuka. */
    public function _startUpload($name, $fileInfo, $isMultiple): void
    {
        $allowed = $this->period()?->isOpen()
            && collect($this->period()->requestedDocuments())->contains(fn (array $document) => $name === 'files.'.$document['key']);
        abort_unless($allowed && ! $isMultiple, 403);

        $this->beginUpload($name, $fileInfo, $isMultiple);
    }

    public function submit(SubmitRegistration $submit): void
    {
        $this->resetErrorBag();
        $period = $this->period();

        if (! $period?->isOpen()) {
            return;
        }

        try {
            $data = $this->validate(
                RegistrationRequest::rulesFor($period, $this->birth_date),
                RegistrationRequest::messagesFor($period),
                RegistrationRequest::attributesFor($period),
            );
        } catch (ValidationException $e) {
            $this->dispatch('registration-invalid');

            throw $e;
        }

        try {
            $registration = $submit->handle($period, $data, $this->files, request()->ip());
        } catch (\InvalidArgumentException $e) {
            $this->addError('phone', $e->getMessage());
            $this->dispatch('registration-invalid');

            return;
        }

        $this->reset();
        $this->done = ['code' => $registration->code, 'name' => $registration->name];
        $this->dispatch('registration-sent');
    }

    public function with(): array
    {
        return [
            'period' => $this->period(),
            'minor' => Registration::isMinor($this->birth_date),
        ];
    }
}; ?>

@php
    $heading = 'text-balance text-3xl font-extrabold leading-tight sm:text-4xl';
    $button = 'inline-flex min-h-12 items-center justify-center rounded-lg bg-woka px-7 font-bold text-white hover:bg-woka-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-woka';
    $link = 'font-bold text-woka underline decoration-2 underline-offset-4 hover:text-woka-700 dark:text-woka-light';
    $when = Locale::longDateTime(...);
    $documents = $period?->requestedDocuments() ?? [];
@endphp

{{-- Isian yang belum dikirim tidak hilang diam-diam saat halaman ditutup atau bahasa diganti. --}}
<div x-data="{ dirty: false }"
     x-on:input="dirty = true"
     x-on:beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = '' }"
     x-on:registration-sent.window="dirty = false; window.scrollTo({ top: 0 })"
     x-on:registration-invalid.window="setTimeout(() => {
         const field = [...$root.querySelectorAll('[data-flux-error]')].find((error) => error.innerText.trim())?.closest('[data-flux-field]');
         field?.scrollIntoView({ block: 'center' });
         field?.querySelector('input, select, textarea, ui-radio, ui-checkbox')?.focus({ preventScroll: true });
     }, 60)">
    @if ($done)
        <section class="mx-auto max-w-xl" role="status" data-test="registration-done">
            <h1 class="{{ $heading }}">{{ __('Pendaftaran terkirim') }}</h1>
            <p class="mt-3 text-lg leading-relaxed">{{ __('Terima kasih, :name. Simpan kode ini untuk melihat hasil seleksi.', ['name' => $done['name']]) }}</p>
            <div class="mt-7 rounded-2xl bg-hutan px-6 py-7 text-center text-white" x-data="{ copied: false }">
                <p class="text-white/80">{{ __('Kode pendaftaran') }}</p>
                <p class="mt-1 select-all font-display text-4xl font-extrabold tracking-wide sm:text-5xl" data-test="registration-code">{{ $done['code'] }}</p>
                <button type="button" x-on:click="navigator.clipboard?.writeText(@js($done['code'])).then(() => copied = true)"
                        class="mt-4 min-h-11 rounded-lg bg-white/12 px-5 font-bold hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                    <span x-show="! copied">{{ __('Salin kode') }}</span><span x-show="copied" x-cloak>{{ __('Kode tersalin') }}</span>
                </button>
            </div>
            <p class="mt-6 leading-relaxed text-hutan/80 dark:text-santan/80">{{ __('Panitia memeriksa pendaftaran, lalu hasilnya tampil di halaman cek status. Kode dan No. HP diperlukan untuk membukanya.') }}</p>
            <div class="mt-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:gap-6">
                <a href="{{ route('registration.status') }}" class="{{ $button }}">{{ __('Cek status pendaftaran') }}</a>
                <a href="{{ route('home') }}" class="{{ $link }} text-center">{{ __('Kembali ke halaman depan') }}</a>
            </div>
        </section>
    @elseif (! $period?->isOpen())
        <section class="mx-auto max-w-xl" data-test="registration-closed">
            @if ($period?->phase() === \App\Enums\RegistrationPhase::Closed)
                <h1 class="{{ $heading }}">{{ __('Pendaftaran sudah ditutup') }}</h1>
                <p class="mt-3 text-lg leading-relaxed">{{ __('Pendaftaran ini ditutup :date. Tanggal berikutnya akan diumumkan di halaman depan.', ['date' => $when($period->closes_at)]) }}</p>
            @else
                <h1 class="{{ $heading }}">{{ __('Pendaftaran belum dibuka') }}</h1>
                <p class="mt-3 text-lg leading-relaxed">{{ $period ? __('Formulir dibuka :date.', ['date' => $when($period->opens_at)]) : __('Tanggal pembukaannya akan diumumkan di halaman depan.') }}</p>
            @endif
            <div class="mt-7 flex flex-col gap-4 sm:flex-row sm:items-center sm:gap-6">
                <a href="{{ route('home') }}#magang" class="{{ $button }}">{{ __('Kembali ke halaman depan') }}</a>
                @if ($period?->phase() === \App\Enums\RegistrationPhase::Closed)
                    <a href="{{ route('registration.status') }}" class="{{ $link }} text-center">{{ __('Cek status pendaftaran') }}</a>
                @endif
            </div>
        </section>
    @else
        <div class="grid gap-10 lg:grid-cols-[1fr_1.35fr] lg:gap-16">
            <div class="lg:sticky lg:top-10 lg:self-start">
                <h1 class="{{ $heading }}">{{ __('Daftar kelas magang') }}</h1>
                <p class="mt-3 text-lg leading-relaxed">{{ $period->name }}</p>
                <p class="mt-4 w-fit rounded-md bg-limau px-3 py-1.5 font-bold text-hutan">{{ __('Dibuka sampai :date', ['date' => $when($period->closes_at)]) }}</p>

                @if ($period->min_age || $period->requirementList() !== [])
                    <h2 class="mt-8 text-xl font-bold">{{ __('Syarat') }}</h2>
                    <ul class="mt-2 list-disc space-y-1.5 ps-5 leading-relaxed marker:text-woka">
                        @if ($period->min_age)
                            <li>{{ __('Usia minimal :age tahun.', ['age' => $period->min_age]) }}</li>
                        @endif
                        @foreach ($period->requirementList() as $requirement)
                            <li lang="id">{{ $requirement }}</li>
                        @endforeach
                    </ul>
                @endif

                @if ($documents !== [])
                    <h2 class="mt-7 text-xl font-bold">{{ __('Dokumen yang disiapkan') }}</h2>
                    <ul class="mt-2 list-disc space-y-1.5 ps-5 leading-relaxed marker:text-woka">
                        @foreach ($documents as $document)
                            <li><span lang="id">{{ $document['label'] }}</span>@unless ($document['required']) {{ __('(opsional)') }}@endunless</li>
                        @endforeach
                    </ul>
                @endif

                <p class="mt-8">{{ __('Sudah mendaftar?') }} <a href="{{ route('registration.status') }}" class="{{ $link }}">{{ __('Cek status pendaftaran') }}</a></p>
            </div>

            <form wire:submit="submit" method="post" onsubmit="return false" novalidate class="space-y-10" data-test="registration-form">
                <p class="text-hutan/75 dark:text-santan/75">{{ __('Semua isian wajib, kecuali yang bertanda opsional.') }}</p>

                <fieldset class="space-y-5">
                    <legend class="mb-4 text-xl font-bold">{{ __('Kelas yang dipilih') }}</legend>
                    @if ($period->languages->count() === 1)
                        <p class="text-lg font-semibold">{{ $period->languages->first()->label() }}</p>
                    @else
                        <flux:radio.group wire:model="language_id" :label="__('Kelas bahasa')">
                            @foreach ($period->languages as $language)
                                <flux:radio :value="(string) $language->id" :label="$language->label()" />
                            @endforeach
                        </flux:radio.group>
                    @endif
                    <flux:radio.group wire:model="language_level" :label="__('Pengalaman belajar bahasa ini')">
                        @foreach (LanguageExperience::cases() as $level)
                            <flux:radio :value="$level->value" :label="$level->label()" />
                        @endforeach
                    </flux:radio.group>
                </fieldset>

                <fieldset class="space-y-5">
                    <legend class="mb-4 text-xl font-bold">{{ __('Data diri') }}</legend>
                    <flux:input wire:model="name" :label="__('Nama lengkap')" :description="__('Sesuai KTP atau kartu pelajar.')" autocomplete="name" maxlength="150" />
                    <div class="grid gap-5 sm:grid-cols-2">
                        <flux:input wire:model="phone" type="tel" inputmode="tel" :label="__('No. HP (WhatsApp)')" autocomplete="tel" placeholder="08xxxxxxxxxx" maxlength="20" />
                        <flux:input wire:model="email" type="email" :label="__('Email (opsional)')" autocomplete="email" maxlength="150" />
                        <flux:input wire:model.live.debounce.400ms="birth_date" type="date" :label="__('Tanggal lahir')" autocomplete="bday" min="1940-01-02" :max="today()->toDateString()" />
                        <flux:radio.group wire:model="gender" :label="__('Jenis kelamin')">
                            @foreach (Gender::cases() as $option)
                                <flux:radio :value="$option->value" :label="$option->label()" />
                            @endforeach
                        </flux:radio.group>
                    </div>
                    <flux:input wire:model="school_name" :label="__('Asal sekolah, kampus, atau tempat kerja')" autocomplete="organization" maxlength="150" />
                    <flux:input wire:model="major" :label="__('Jurusan atau bidang (opsional)')" maxlength="100" />
                    <flux:textarea wire:model="motivation" :label="__('Alasan mendaftar (opsional)')" rows="3" maxlength="500" />
                </fieldset>

                @if ($minor)
                    <fieldset class="space-y-5" wire:key="guardian" data-test="registration-guardian">
                        <legend class="mb-1 text-xl font-bold">{{ __('Orang tua atau wali') }}</legend>
                        <p class="text-hutan/75 dark:text-santan/75">{{ __('Pendaftar di bawah :age tahun perlu persetujuan orang tua atau wali.', ['age' => Registration::ADULT_AGE]) }}</p>
                        <flux:input wire:model="guardian_name" :label="__('Nama orang tua atau wali')" maxlength="150" />
                        <div class="grid gap-5 sm:grid-cols-2">
                            <flux:select wire:model="guardian_relationship" :label="__('Hubungan')">
                                <flux:select.option value="">{{ __('Pilih hubungan') }}</flux:select.option>
                                @foreach (GuardianRelationship::cases() as $option)
                                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:input wire:model="guardian_phone" type="tel" inputmode="tel" :label="__('No. HP orang tua atau wali')" placeholder="08xxxxxxxxxx" maxlength="20" />
                        </div>
                        <flux:checkbox wire:model="guardian_consent" :label="__('Orang tua atau wali mengetahui dan menyetujui pendaftaran ini.')" />
                    </fieldset>
                @endif

                @if ($documents !== [])
                    <fieldset class="space-y-5">
                        <legend class="mb-1 text-xl font-bold">{{ __('Dokumen') }}</legend>
                        <p class="text-hutan/75 dark:text-santan/75">{{ __('PDF, JPG, atau PNG. Ukuran maksimal :size MB per berkas.', ['size' => intdiv(RegistrationRequest::DOCUMENT_MAX_KB, 1024)]) }}</p>
                        @foreach ($documents as $document)
                            <div wire:key="document-{{ $document['key'] }}">
                                <flux:input type="file" wire:model="files.{{ $document['key'] }}" accept="application/pdf,image/jpeg,image/png"
                                            :label="$document['label'].($document['required'] ? '' : ' '.__('(opsional)'))" />
                                <p wire:loading wire:target="files.{{ $document['key'] }}" class="mt-1 text-sm font-semibold text-woka dark:text-woka-light">{{ __('Mengunggah…') }}</p>
                            </div>
                        @endforeach
                    </fieldset>
                @endif

                <fieldset class="space-y-4">
                    <legend class="mb-3 text-xl font-bold">{{ __('Persetujuan data pribadi') }}</legend>
                    <p class="leading-relaxed text-hutan/80 dark:text-santan/80">{{ __('Data di formulir ini dipakai panitia Poltekkes Kemenkes Manado untuk seleksi kelas dan, bila diterima, untuk membuat akun Wokabulari. Hanya panitia dan pimpinan program yang bisa membukanya. Perbaikan atau penghapusan data bisa diminta ke panitia.') }}</p>
                    <flux:checkbox wire:model="consent" :label="__('Saya menyetujui penggunaan data ini dan memastikan isinya benar.')" />
                </fieldset>

                <div>
                    @if ($errors->any())
                        <p class="mb-4 font-semibold text-rica" role="alert">{{ __('Belum terkirim. Periksa lagi isian yang ditandai merah.') }}</p>
                    @endif
                    <button type="submit" class="{{ $button }} w-full disabled:cursor-wait disabled:opacity-60 sm:w-auto" wire:loading.attr="disabled" wire:target="submit, files">
                        <span wire:loading.remove wire:target="submit">{{ __('Kirim pendaftaran') }}</span>
                        <span wire:loading wire:target="submit">{{ __('Mengirim…') }}</span>
                    </button>
                </div>
            </form>
        </div>
    @endif
</div>
