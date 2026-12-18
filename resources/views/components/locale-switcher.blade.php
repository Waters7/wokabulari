{{-- Pilihan bahasa untuk tamu (halaman masuk dsb.); pengguna masuk memilih di Pengaturan → Tampilan. --}}
<form method="POST" action="{{ route('locale.update') }}" {{ $attributes->class('flex items-center justify-center gap-1 text-xs') }} data-test="locale-switcher">
    @csrf
    <flux:icon.language class="size-4 text-hutan/45 dark:text-santan/40" />
    @foreach (\App\Support\Locale::options() as $code => $name)
        @if (! $loop->first)
            <span aria-hidden="true" class="text-hutan/30 dark:text-santan/30">·</span>
        @endif
        <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}"
                @class(['rounded px-1.5 py-1 hover:underline', 'font-bold text-woka dark:text-woka-light' => app()->getLocale() === $code, 'text-hutan/60 dark:text-santan/55' => app()->getLocale() !== $code])
                @if (app()->getLocale() === $code) aria-current="true" @endif>
            {{ $name }}
        </button>
    @endforeach
</form>
