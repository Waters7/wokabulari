<?php

use App\Support\Locale;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Tampilan')] class extends Component {
    public string $locale = 'id';

    public function mount(): void
    {
        $this->locale = auth()->user()->preferredLocale();
    }

    public function updatedLocale(string $value): void
    {
        if (! Locale::isSupported($value)) {
            $this->locale = auth()->user()->preferredLocale();

            return;
        }

        auth()->user()->update(['locale' => $value]);
        session()->put('locale', $value);

        // Muat ulang penuh agar seluruh menu ikut berganti bahasa.
        $this->redirect(route('appearance.edit'));
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('Tampilan')" :subheading="__('Pilih bahasa serta mode terang, gelap, atau ikuti perangkat.')">
        <div class="space-y-6">
            <flux:radio.group wire:model.live="locale" :label="__('Bahasa')" variant="segmented" data-test="locale-picker">
                @foreach (Locale::options() as $code => $name)
                    <flux:radio :value="$code">{{ $name }}</flux:radio>
                @endforeach
            </flux:radio.group>

            {{-- Tandai bahwa pengguna sudah memilih sendiri agar bawaan "terang" tidak menimpa pilihan "Perangkat". --}}
            <flux:radio.group x-data :label="__('Mode')" variant="segmented" x-model="$flux.appearance" x-on:click="try { localStorage.setItem('wokabulari.appearance-chosen', '1') } catch (e) {}">
                <flux:radio value="light" icon="sun">{{ __('Terang') }}</flux:radio>
                <flux:radio value="dark" icon="moon">{{ __('Gelap') }}</flux:radio>
                <flux:radio value="system" icon="computer-desktop">{{ __('Perangkat') }}</flux:radio>
            </flux:radio.group>
        </div>
    </x-pages::settings.layout>
</section>
