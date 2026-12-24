<?php

use App\Enums\RegistrationStatus;
use App\Models\Registration;
use App\Models\RegistrationPeriod;
use App\Support\Phone;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Pendaftar kelas magang per periode; panitia menyeleksi, pimpinan hanya membaca.
 */
new #[Title('Pendaftaran magang')] class extends Component {
    use WithPagination;

    #[Url(as: 'periode')]
    public ?int $periodId = null;

    #[Url(as: 'status', except: 'submitted')]
    public string $status = 'submitted';

    #[Url(as: 'bahasa', except: '')]
    public string $language = '';

    #[Url(as: 'cari', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Registration::class);

        if (! $this->periodId || ! RegistrationPeriod::query()->whereKey($this->periodId)->exists()) {
            $this->periodId = (RegistrationPeriod::forPublic() ?? RegistrationPeriod::query()->latest('id')->first())?->id;
        }
    }

    public function updated(string $property): void
    {
        if ($property === 'periodId') {
            $this->language = '';
        }
        $this->resetPage();
    }

    public function with(): array
    {
        $period = $this->periodId ? RegistrationPeriod::query()->with('languages')->find($this->periodId) : null;
        $needle = trim($this->search);
        $digits = Phone::normalize($needle);
        $base = Registration::query()->where('registration_period_id', $period->id ?? 0)
            ->when($this->language !== '', fn ($query) => $query->where('language_id', (int) $this->language));

        return [
            'period' => $period,
            'periods' => RegistrationPeriod::query()->orderByRaw('opens_at is null desc')->orderByDesc('opens_at')->get(['id', 'name']),
            'counts' => (clone $base)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'registrations' => (clone $base)->with('language')->withCount('documents')
                ->when(RegistrationStatus::tryFrom($this->status), fn ($query, $status) => $query->where('status', $status))
                ->when($needle !== '', fn ($query) => $query->where(fn ($where) => $where
                    ->where('name', 'like', "%{$needle}%")->orWhere('school_name', 'like', "%{$needle}%")->orWhere('code', 'like', "%{$needle}%")
                    ->when(strlen((string) $digits) >= 5, fn ($inner) => $inner->orWhere('phone', 'like', "%{$digits}%"))))
                ->oldest()->oldest('id')->paginate(30),
            'canManage' => auth()->user()->can('create', RegistrationPeriod::class),
        ];
    }
}; ?>

<div>
    <x-page-header :title="__('Pendaftaran magang')" :subtitle="__('Pendaftar dari halaman depan, untuk diseleksi lalu dibuatkan akun peserta.')">
        <x-slot:actions>
            @if ($period && $counts->sum() > 0)
                <flux:button icon="table-cells" :href="route('master.registrations.excel', $period)">{{ __('Unduh Excel') }}</flux:button>
            @endif
            @if ($canManage)
                <flux:button variant="primary" icon="cog-6-tooth" :href="route('master.registrations.periods')" wire:navigate>{{ __('Atur periode') }}</flux:button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (! $period)
        <x-empty-state :title="__('Belum ada periode pendaftaran')" :description="__('Buat periode dulu: tanggal buka dan tutup, kelas bahasa, syarat, dan dokumen.')">
            @if ($canManage)
                <flux:button variant="primary" icon="plus" :href="route('master.registrations.periods')" wire:navigate>{{ __('Buat periode') }}</flux:button>
            @endif
        </x-empty-state>
    @else
        <x-card class="mb-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="font-display text-lg font-bold leading-tight">{{ $period->name }}</h2>
                        <x-status-badge :status="$period->phase()" />
                    </div>
                    <p class="mt-1 text-sm text-hutan/70 dark:text-santan/70">
                        {{ $period->opens_at && $period->closes_at ? __(':opens sampai :closes WITA', ['opens' => tanggal_jam($period->opens_at), 'closes' => tanggal_jam($period->closes_at)]) : __('Tanggal buka dan tutup belum diisi, jadi formulirnya belum tampil untuk umum.') }}
                    </p>
                </div>
                @if ($periods->count() > 1)
                    <flux:select wire:model.live="periodId" class="sm:max-w-56" :aria-label="__('Periode')">
                        @foreach ($periods as $option)
                            <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
            </div>
        </x-card>

        <div class="mb-3 flex flex-col gap-2">
            <div class="grid grid-cols-2 gap-1 rounded-xl bg-white p-1 ring-1 ring-woka-100 sm:grid-cols-4 dark:bg-hutan-900 dark:ring-hutan-800" role="group" aria-label="{{ __('Status pendaftaran') }}">
                @foreach ([...collect(RegistrationStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all(), 'all' => __('Semua')] as $key => $label)
                    <button type="button" wire:click="$set('status', '{{ $key }}')" aria-pressed="{{ $status === $key ? 'true' : 'false' }}"
                            @class(['min-h-11 rounded-lg px-2 text-sm font-semibold leading-tight transition', 'bg-woka text-white' => $status === $key, 'text-hutan/70 hover:bg-woka-50 dark:text-santan/70 dark:hover:bg-hutan-800' => $status !== $key])>
                        {{ $label }} ({{ $key === 'all' ? $counts->sum() : ($counts[$key] ?? 0) }})
                    </button>
                @endforeach
            </div>
            <div class="flex flex-col gap-2 sm:flex-row">
                @if ($period->languages->count() > 1)
                    <flux:select wire:model.live="language" class="sm:max-w-52" :aria-label="__('Kelas bahasa')">
                        <flux:select.option value="">{{ __('Semua bahasa') }}</flux:select.option>
                        @foreach ($period->languages as $option)
                            <flux:select.option :value="$option->id">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Cari nama, asal, kode, atau No. HP')" class="min-w-0 sm:flex-1" clearable />
            </div>
        </div>

        <x-card :padding="false">
            @if ($registrations->isEmpty())
                <p class="p-4 text-sm text-hutan/70 sm:p-5 dark:text-santan/70" data-test="registrations-empty">
                    {{ $search !== '' || $language !== '' ? __('Tidak ada yang cocok.') : ($status === 'submitted' && $counts->sum() > 0 ? __('Semua pendaftar sudah diseleksi.') : __('Belum ada pendaftar.')) }}
                </p>
            @else
                <ul class="divide-y divide-woka-100 dark:divide-hutan-800">
                    @foreach ($registrations as $registration)
                        <li wire:key="registration-{{ $registration->id }}">
                            <a href="{{ route('master.registrations.show', $registration) }}" wire:navigate class="flex items-center gap-3 px-4 py-3 hover:bg-woka-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-woka sm:px-5 dark:hover:bg-hutan-800">
                                <div class="min-w-0 flex-1">
                                    <p class="break-words font-semibold">{{ $registration->name }}</p>
                                    <p class="break-words text-sm text-hutan/70 dark:text-santan/70">{{ $registration->language->label() }}, {{ __(':age tahun', ['age' => $registration->age()]) }}, {{ $registration->school_name }}</p>
                                    <p class="text-xs text-hutan/60 dark:text-santan/60">{{ __('Mendaftar :date', ['date' => tanggal_jam($registration->created_at)]) }}@if ($registration->documents_count), {{ jumlah(':count dokumen', $registration->documents_count, ['count' => $registration->documents_count]) }}@endif</p>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    @if ($status === 'all')
                                        <x-status-badge :status="$registration->status" />
                                    @endif
                                    @if ($registration->isEnrolled())
                                        <flux:badge size="sm" color="teal">{{ __('Akun dibuat') }}</flux:badge>
                                    @endif
                                </div>
                                <flux:icon.chevron-right class="size-4 shrink-0 text-hutan/40 dark:text-santan/40" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
        <div class="mt-4">{{ $registrations->links() }}</div>
    @endif
</div>
