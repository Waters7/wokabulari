<?php

use App\Actions\Evaluations\PublishEvaluation;
use App\Models\ProgramEvaluation;
use App\Services\Evaluations\EvaluationCompletion;
use App\Support\Phone;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Monitoring pengisian survei: siapa yang sudah dan belum mengisi. Isi jawaban tetap anonim.
 */
new #[Title('Pengisian survei')] class extends Component {
    public ProgramEvaluation $evaluation;

    #[Url(as: 'status', except: 'belum')]
    public string $status = 'belum';

    #[Url(as: 'peran', except: '')]
    public string $role = '';

    #[Url(as: 'cari', except: '')]
    public string $search = '';

    public function mount(ProgramEvaluation $evaluation): void
    {
        $this->authorize('viewCompletion', $evaluation);
        $this->evaluation = $evaluation->load('batches');
    }

    public function remind(PublishEvaluation $publish): void
    {
        $this->authorize('remind', $this->evaluation);

        try {
            $count = $publish->remindPending($this->evaluation, auth()->user());
        } catch (\InvalidArgumentException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: jumlah('Pengingat dikirim ke :count orang.', $count, ['count' => $count]));
    }

    public function with(EvaluationCompletion $completion): array
    {
        $all = $completion->rows($this->evaluation);
        $byRole = $this->role !== '' ? $all->where('role', $this->role) : $all;
        $needle = mb_strtolower(trim($this->search));

        $rows = $byRole
            ->when($this->status === 'belum', fn ($c) => $c->where('responded', false))
            ->when($this->status === 'sudah', fn ($c) => $c->where('responded', true))
            ->when($needle !== '', fn ($c) => $c->filter(fn ($row) => str_contains(mb_strtolower($row['user']->name.' '.$row['group']), $needle)))
            ->values();

        return [
            'rows' => $rows,
            'total' => $byRole->count(),
            'done' => $byRole->where('responded', true)->count(),
            'roles' => $all->pluck('role')->unique()->values(),
            'canRemind' => auth()->user()->can('remind', $this->evaluation),
        ];
    }
}; ?>

<div>
    <x-page-header :title="__('Pengisian survei')" :subtitle="$evaluation->title" :back="route('manage.evaluations.show', $evaluation)">
        @if ($canRemind)
            <x-slot:actions>
                <x-confirm-button action="remind" :label="__('Ingatkan yang belum')" icon="bell-alert" variant="primary" size="base"
                                  :title="__('Kirim pengingat?')" :message="__('Notifikasi dikirim hanya ke yang belum mengisi. Pengingat bisa dikirim lagi setelah 1 jam.')" :confirmLabel="__('Ya, kirim')" />
            </x-slot:actions>
        @endif
    </x-page-header>

    <flux:callout icon="eye-slash" color="zinc" class="mb-4"
                  :text="__('Daftar ini hanya menunjukkan sudah atau belum mengisi. Isi jawaban tetap anonim dan tidak bisa dihubungkan ke nama.')" />

    <x-card class="mb-4">
        <div class="flex items-end justify-between gap-3">
            <div>
                <p class="text-sm text-hutan/60 dark:text-santan/60">{{ __('Sudah mengisi') }}</p>
                <p class="font-display text-3xl font-extrabold" data-test="completion-count">{{ $done }}<span class="text-lg font-bold text-hutan/50 dark:text-santan/50">/{{ $total }}</span></p>
            </div>
            <p class="text-sm font-semibold text-rica">{{ __(':count belum', ['count' => $total - $done]) }}</p>
        </div>
        <div class="mt-2 h-2 overflow-hidden rounded-full bg-woka-50 dark:bg-hutan-800">
            <div class="h-full rounded-full bg-woka" style="width: {{ $total ? round($done / $total * 100) : 0 }}%"></div>
        </div>
    </x-card>

    <div class="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center">
        <div class="flex gap-1 rounded-xl bg-white p-1 ring-1 ring-woka-100 dark:bg-hutan-900 dark:ring-hutan-800" role="group" aria-label="{{ __('Status pengisian') }}">
            @foreach (['belum' => __('Belum'), 'sudah' => __('Sudah'), 'semua' => __('Semua')] as $key => $label)
                <button type="button" wire:click="$set('status', '{{ $key }}')" aria-pressed="{{ $status === $key ? 'true' : 'false' }}"
                        @class(['min-h-10 flex-1 rounded-lg px-3 text-sm font-semibold transition', 'bg-woka text-white' => $status === $key, 'text-hutan/70 hover:bg-woka-50 dark:text-santan/70 dark:hover:bg-hutan-800' => $status !== $key])>
                    {{ $label }}
                </button>
            @endforeach
        </div>
        @if ($roles->count() > 1)
            <flux:select wire:model.live="role" class="sm:max-w-44" :aria-label="__('Kelompok')">
                <flux:select.option value="">{{ __('Semua kelompok') }}</flux:select.option>
                <flux:select.option value="participant">{{ __('Peserta') }}</flux:select.option>
                <flux:select.option value="teacher">{{ __('Pengajar') }}</flux:select.option>
            </flux:select>
        @endif
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Cari nama atau kelas')" class="min-w-0 sm:flex-1" clearable />
    </div>

    <x-card :padding="false">
        @if ($rows->isEmpty())
            <p class="p-4 text-sm text-hutan/60 sm:p-5 dark:text-santan/60" data-test="completion-empty">
                {{ $status === 'belum' && $search === '' ? __('Semua sudah mengisi.') : __('Tidak ada yang cocok.') }}
            </p>
        @else
            <ul class="divide-y divide-woka-100 dark:divide-hutan-800">
                @foreach ($rows as $row)
                    <li class="flex items-center gap-3 px-4 py-2.5 sm:px-5" wire:key="cr-{{ $row['user']->id }}">
                        <div class="min-w-0 flex-1">
                            <p class="break-words font-semibold">{{ $row['user']->name }}</p>
                            <p class="break-words text-xs text-hutan/60 dark:text-santan/60">{{ $row['role'] === 'teacher' ? __('Pengajar') : __('Peserta') }}{{ $row['group'] ? ' · '.$row['group'] : '' }}</p>
                        </div>
                        @if (! $row['responded'] && $row['user']->phone)
                            <flux:button size="sm" variant="ghost" icon="phone" :href="Phone::telLink($row['user']->phone)" :aria-label="__('Telepon :name', ['name' => $row['user']->name])" />
                        @endif
                        <flux:badge size="sm" :color="$row['responded'] ? 'green' : 'red'">{{ $row['responded'] ? __('Sudah') : __('Belum') }}</flux:badge>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
</div>
