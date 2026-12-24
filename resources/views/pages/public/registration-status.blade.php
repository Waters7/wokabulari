<?php

use App\Actions\Registrations\FindRegistration;
use App\Models\Registration;
use App\Support\Locale;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Cek hasil seleksi kelas magang dengan kode pendaftaran dan No. HP.
 */
new #[Layout('layouts::public')] #[Title('Cek status pendaftaran')] class extends Component {
    public string $code = '';

    public string $phone = '';

    #[Locked]
    public ?int $registrationId = null;

    /** Setiap permintaan, termasuk saat formulir dikirim, memakai bahasa pilihan di halaman depan. */
    public function boot(): void
    {
        Locale::applyPublic(request());
    }

    public function check(FindRegistration $find): void
    {
        $this->registrationId = null;
        $this->validate(['code' => ['required', 'string', 'max:20'], 'phone' => ['required', 'string', 'max:20']], [], ['code' => __('kode pendaftaran'), 'phone' => __('No. HP')]);

        try {
            $this->registrationId = $find->handle($this->code, $this->phone, request()->ip())->id;
        } catch (\InvalidArgumentException $e) {
            $this->addError('code', $e->getMessage());
        }
    }

    public function again(): void
    {
        $this->reset();
    }

    public function with(): array
    {
        return ['registration' => $this->registrationId ? Registration::query()->with(['period', 'language', 'user'])->find($this->registrationId) : null];
    }
}; ?>

@use('App\Enums\RegistrationStatus')
@php
    $heading = 'text-balance text-3xl font-extrabold leading-tight sm:text-4xl';
    $button = 'inline-flex min-h-12 items-center justify-center rounded-lg bg-woka px-7 font-bold text-white hover:bg-woka-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-woka';
    $link = 'font-bold text-woka underline decoration-2 underline-offset-4 hover:text-woka-700 dark:text-woka-light';
    $longDate = Locale::longDate(...);
@endphp

<div class="mx-auto max-w-xl">
    <h1 class="{{ $heading }}">{{ __('Cek status pendaftaran') }}</h1>

    @if ($registration)
        <div role="status" class="mt-6" data-test="registration-result">
            <p @class([
                'w-fit rounded-md px-3 py-1.5 text-lg font-bold',
                'bg-limau text-hutan' => $registration->status === RegistrationStatus::Accepted,
                'bg-santan-200 text-hutan dark:bg-hutan-800 dark:text-santan' => $registration->status !== RegistrationStatus::Accepted,
            ])>{{ $registration->status->label() }}</p>
            <p class="mt-4 text-lg leading-relaxed">
                {{ match (true) {
                    $registration->status === RegistrationStatus::Accepted && $registration->isEnrolled() => __('Selamat! Akun Wokabulari sudah dibuat. Masuk dengan No. HP yang didaftarkan; kata sandi awalnya diberikan panitia.'),
                    $registration->status === RegistrationStatus::Accepted => __('Selamat! Panitia akan memberi tahu jadwal kelas dan cara masuk ke Wokabulari.'),
                    $registration->status === RegistrationStatus::Rejected => __('Pendaftaran ini belum bisa diterima pada periode ini. Terima kasih sudah mendaftar.'),
                    default => __('Panitia masih memeriksa pendaftaran. Hasilnya akan tampil di halaman ini.'),
                } }}
            </p>
            <dl class="mt-7 divide-y divide-woka-200 border-y border-woka-200 dark:divide-hutan-800 dark:border-hutan-800">
                @foreach ([
                    __('Nama') => $registration->name,
                    __('Kelas bahasa') => $registration->language->label(),
                    __('Periode') => $registration->period->name,
                    __('Tanggal daftar') => $longDate($registration->created_at),
                    __('Kode pendaftaran') => $registration->code,
                ] as $label => $value)
                    <div class="flex flex-wrap justify-between gap-x-6 py-3"><dt class="text-hutan/70 dark:text-santan/70">{{ $label }}</dt><dd class="font-bold">{{ $value }}</dd></div>
                @endforeach
            </dl>
            <div class="mt-7 flex flex-col gap-4 sm:flex-row sm:items-center sm:gap-6">
                @if ($registration->isEnrolled())
                    <a href="{{ route('login') }}" class="{{ $button }}">{{ __('Masuk ke Wokabulari') }}</a>
                @endif
                <button type="button" wire:click="again" class="{{ $link }} min-h-11">{{ __('Cek pendaftaran lain') }}</button>
            </div>
        </div>
    @else
        <p class="mt-3 text-lg leading-relaxed">{{ __('Isi kode yang tampil setelah formulir dikirim dan No. HP yang didaftarkan.') }}</p>
        <form wire:submit="check" method="post" onsubmit="return false" novalidate class="mt-7 space-y-5">
            <flux:input wire:model="code" :label="__('Kode pendaftaran')" placeholder="MG-XXXXXX" autocomplete="off" autocapitalize="characters" maxlength="20" />
            <flux:input wire:model="phone" type="tel" inputmode="tel" :label="__('No. HP')" placeholder="08xxxxxxxxxx" autocomplete="tel" maxlength="20" />
            <button type="submit" class="{{ $button }} w-full disabled:cursor-wait disabled:opacity-60 sm:w-auto" wire:loading.attr="disabled">{{ __('Lihat status') }}</button>
        </form>
        <p class="mt-7 text-hutan/75 dark:text-santan/75">{{ __('Kode hilang? Hubungi panitia dengan menyebut nama dan No. HP.') }} <a href="{{ route('home') }}" class="{{ $link }}">{{ __('Kembali ke halaman depan') }}</a></p>
    @endif
</div>
