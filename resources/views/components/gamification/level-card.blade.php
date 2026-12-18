{{-- Kartu level + streak (dipakai di beranda peserta, halaman poin, dan portal wali). Gaya minimalis: kartu datar, satu aksen. --}}
@props(['progress', 'streak' => null, 'week' => null, 'name' => null])

@php($level = $progress['level'])
<section {{ $attributes->class('rounded-2xl bg-white p-5 ring-1 ring-zinc-200/70 dark:bg-hutan-900 dark:ring-hutan-800') }}>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-[0.12em] text-hutan/45 dark:text-santan/45">{{ $name ? __('Level :name', ['name' => $name]) : __('Level kamu') }}</p>
            <p class="mt-1 font-display text-2xl font-extrabold leading-tight">{{ $level?->name ?? __('Kemangi') }}</p>
            <p class="text-sm text-hutan/60 dark:text-santan/60">
                {{ jumlah(':count poin', $progress['points'], ['count' => angka($progress['points'])]) }} @if ($week !== null)<span class="text-woka dark:text-woka-light">{{ __('· +:count minggu ini', ['count' => angka($week)]) }}</span>@endif
            </p>
        </div>
        @if ($streak)
            <div class="flex shrink-0 items-center gap-1 rounded-full bg-orange-50 px-2.5 py-1 text-sm font-semibold text-orange-700 dark:bg-orange-500/10 dark:text-orange-300"
                 title="{{ __('Streak terpanjang :longest_streak hari', ['longest_streak' => $streak->longest_streak]) }}">
                <flux:icon.fire variant="micro" @class(['size-4', 'animate-flame' => $streak->current_streak > 0, 'opacity-40' => $streak->current_streak === 0]) />
                {{ jumlah(':current_streak hari', $streak->current_streak, ['current_streak' => $streak->current_streak]) }}
            </div>
        @endif
    </div>
    <div class="mt-4">
        <div class="h-1.5 overflow-hidden rounded-full bg-zinc-100 dark:bg-hutan-800" role="progressbar" aria-valuenow="{{ $progress['progress'] }}" aria-valuemin="0" aria-valuemax="100">
            <div class="h-full rounded-full bg-woka transition-all dark:bg-woka-light" style="width: {{ $progress['progress'] }}%"></div>
        </div>
        <p class="mt-1.5 text-xs text-hutan/50 dark:text-santan/50">
            @if ($progress['next'])
                {{ __(':count poin lagi menuju :name', ['count' => angka($progress['remaining']), 'name' => $progress['next']->name]) }}
            @else
                {{ __('Level tertinggi — Woku Komplit!') }}
            @endif
        </p>
    </div>
</section>
