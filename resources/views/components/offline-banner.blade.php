{{-- Pita status koneksi. Disembunyikan bila halaman punya pemberitahuan sendiri ([data-offline-inline], mis. pengerjaan quiz). --}}
<div {{ $attributes->class(['offline-banner print:hidden']) }} role="status" aria-live="polite"
     x-data x-init="$store.network.failedText = @js(__('Tidak ada koneksi. Data belum terkirim, coba lagi setelah tersambung.'))">
    <template x-if="$store.network.offline">
        <div class="flex items-center gap-3 rounded-xl bg-rica px-3 py-2 text-white shadow-lg" data-test="offline-banner">
            <flux:icon.signal-slash class="size-5 shrink-0" />
            <div class="min-w-0 flex-1 text-sm leading-snug">
                <p class="font-bold">{{ __('Tidak ada koneksi') }}</p>
                <p>{{ __('Periksa mode pesawat, data seluler, atau Wi-Fi.') }}</p>
            </div>
            <button type="button" x-on:click="$store.network.check()" x-bind:disabled="$store.network.checking"
                    class="min-h-11 shrink-0 rounded-lg bg-white/15 px-3 text-sm font-bold hover:bg-white/25 disabled:opacity-60">
                {{ __('Coba lagi') }}
            </button>
        </div>
    </template>
    <template x-if="$store.network.restored">
        <div class="flex items-center gap-3 rounded-xl bg-woka px-3 py-2 text-sm font-bold text-white shadow-lg">
            <flux:icon.signal class="size-5 shrink-0" />
            {{ __('Koneksi kembali.') }}
        </div>
    </template>
</div>
