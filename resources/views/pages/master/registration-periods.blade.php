<?php

use App\Actions\Registrations\SaveRegistrationPeriod;
use App\Http\Requests\RegistrationPeriodRequest;
use App\Livewire\Concerns\WithCrudModal;
use App\Models\Language;
use App\Models\RegistrationPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Periode pendaftaran magang: tanggal, bahasa, syarat, dan dokumen yang diminta.
 */
new #[Title('Periode pendaftaran')] class extends Component {
    use WithCrudModal;

    protected function modelClass(): string
    {
        return RegistrationPeriod::class;
    }

    protected function defaults(): array
    {
        return ['name' => '', 'opens_at' => '', 'closes_at' => '', 'languages' => [], 'min_age' => '', 'requirements' => '', 'documents' => []];
    }

    protected function fillFrom(Model $model): array
    {
        return [
            'name' => $model->name,
            'opens_at' => $model->opens_at?->format('Y-m-d\TH:i') ?? '',
            'closes_at' => $model->closes_at?->format('Y-m-d\TH:i') ?? '',
            'languages' => $model->languages->modelKeys() === [] ? [] : array_map('strval', $model->languages->modelKeys()),
            'min_age' => $model->min_age ?? '',
            'requirements' => $model->requirements ?? '',
            'documents' => $model->requestedDocuments(),
        ];
    }

    protected function formRules(): array
    {
        return RegistrationPeriodRequest::rulesFor();
    }

    protected function labels(): array
    {
        return RegistrationPeriodRequest::attributesFor();
    }

    protected function persist(array $data, ?Model $model): void
    {
        try {
            app(SaveRegistrationPeriod::class)->handle($data, $model instanceof RegistrationPeriod ? $model : null);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['form.opens_at' => $e->getMessage()]);
        }
    }

    protected function deleteBlockedReason(Model $model): ?string
    {
        return $model->registrations()->exists() ? __('Periode ini sudah punya pendaftar, jadi tidak bisa dihapus.') : null;
    }

    public function addDocument(string $label = ''): void
    {
        $this->authorize('create', RegistrationPeriod::class);

        if (count($this->form['documents']) < RegistrationPeriodRequest::MAX_DOCUMENTS) {
            $this->form['documents'][] = ['key' => Str::lower(Str::random(8)), 'label' => $label, 'required' => true];
        }
    }

    public function removeDocument(int $index): void
    {
        unset($this->form['documents'][$index]);
        $this->form['documents'] = array_values($this->form['documents']);
        $this->resetErrorBag();
    }

    public function with(): array
    {
        return [
            'periods' => RegistrationPeriod::query()->with('languages')->withCount('registrations')
                ->orderByRaw('opens_at is null desc')->orderByDesc('opens_at')->paginate(15),
            'languages' => Language::query()->orderBy('name')->get(),
            'suggestions' => array_diff(['KTP', 'Pas foto', 'Ijazah atau surat aktif kuliah', 'Sertifikat bahasa'], array_column($this->form['documents'] ?? [], 'label')),
        ];
    }
}; ?>

<div>
    <x-page-header :title="__('Periode pendaftaran')" :subtitle="__('Formulir di halaman depan terbuka dan tertutup sendiri sesuai tanggal di sini.')" :back="route('master.registrations')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="create">{{ __('Periode baru') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    @if ($periods->isEmpty())
        <x-empty-state :title="__('Belum ada periode pendaftaran')" :description="__('Tanggal boleh dikosongkan dulu. Formulir baru tampil untuk umum setelah tanggal buka dan tutup diisi.')" />
    @else
        <ul class="space-y-3">
            @foreach ($periods as $period)
                <li wire:key="period-{{ $period->id }}">
                    <x-card>
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="font-display text-lg font-bold leading-tight">{{ $period->name }}</h2>
                                    <x-status-badge :status="$period->phase()" />
                                </div>
                                <p class="mt-1 text-sm">{{ $period->opens_at && $period->closes_at ? __(':opens sampai :closes WITA', ['opens' => tanggal_jam($period->opens_at), 'closes' => tanggal_jam($period->closes_at)]) : __('Tanggal belum diisi') }}</p>
                                <p class="mt-1 text-sm text-hutan/70 dark:text-santan/70">
                                    {{ $period->languages->map(fn ($language) => $language->label())->join(', ') }}.
                                    {{ $period->min_age ? __('Usia minimal :age tahun.', ['age' => $period->min_age]) : __('Tanpa batas usia.') }}
                                    {{ $period->requestedDocuments() === [] ? __('Tanpa dokumen.') : __('Dokumen: :list.', ['list' => implode(', ', array_column($period->requestedDocuments(), 'label'))]) }}
                                </p>
                                <a href="{{ route('master.registrations', ['periode' => $period->id, 'status' => 'all']) }}" wire:navigate class="mt-2 inline-flex min-h-9 items-center text-sm font-semibold text-woka underline underline-offset-2 dark:text-woka-light">{{ jumlah(':count pendaftar', $period->registrations_count, ['count' => $period->registrations_count]) }}</a>
                            </div>
                            <div class="flex shrink-0">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $period->id }})" :aria-label="__('Ubah')" />
                                @if ($period->registrations_count === 0)
                                    <x-confirm-button action="delete({{ $period->id }})" :title="__('Hapus periode :name?', ['name' => $period->name])" />
                                @endif
                            </div>
                        </div>
                    </x-card>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $periods->links() }}</div>
    @endif

    <flux:modal wire:model.self="showForm" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? __('Ubah periode') : __('Periode baru') }}</flux:heading>

            <flux:input wire:model="form.name" :label="__('Nama periode')" :placeholder="__('Kelas magang Februari 2027')" required />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.opens_at" type="datetime-local" :label="__('Dibuka (WITA)')" />
                <flux:input wire:model="form.closes_at" type="datetime-local" :label="__('Ditutup (WITA)')" />
            </div>
            <p class="text-sm text-hutan/70 dark:text-santan/70">{{ __('Kosongkan kedua tanggal bila belum diputuskan. Halaman depan tetap menulis “Pendaftaran belum dibuka”.') }}</p>

            <flux:checkbox.group wire:model="form.languages" :label="__('Kelas bahasa yang dibuka')">
                <div class="grid grid-cols-2 gap-2">
                    @foreach ($languages as $language)
                        <flux:checkbox :value="(string) $language->id" :label="$language->label()" />
                    @endforeach
                </div>
            </flux:checkbox.group>

            <flux:input wire:model="form.min_age" type="number" min="10" max="60" inputmode="numeric" :label="__('Usia minimal (opsional)')" :description="__('Pendaftar di bawah 18 tahun selalu diminta mengisi data dan persetujuan orang tua atau wali.')" />
            <flux:textarea wire:model="form.requirements" rows="4" maxlength="2000" :label="__('Syarat pendaftar (opsional)')" :description="__('Satu baris satu syarat. Tampil di samping formulir.')" />

            <fieldset class="space-y-3 rounded-2xl border border-woka-100 p-4 dark:border-hutan-800">
                <legend class="px-1 text-sm font-semibold">{{ __('Dokumen yang diunggah') }}</legend>
                @forelse ($form['documents'] ?? [] as $i => $document)
                    <div wire:key="document-{{ $document['key'] }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-woka-100 pb-3 last:border-0 last:pb-0 dark:border-hutan-800">
                        <div class="min-w-0 basis-full"><flux:input wire:model="form.documents.{{ $i }}.label" :label="__('Nama dokumen :number', ['number' => $i + 1])" maxlength="100" /></div>
                        <div class="flex-1"><flux:switch wire:model="form.documents.{{ $i }}.required" :label="__('Wajib diunggah')" align="left" /></div>
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeDocument({{ $i }})">{{ __('Hapus') }}</flux:button>
                    </div>
                @empty
                    <p class="text-sm text-hutan/70 dark:text-santan/70">{{ __('Belum ada. Pendaftar tidak perlu mengunggah apa pun.') }}</p>
                @endforelse
                @if (count($form['documents'] ?? []) < RegistrationPeriodRequest::MAX_DOCUMENTS)
                    <div class="flex flex-wrap gap-2">
                        @foreach ($suggestions as $suggestion)
                            <flux:button size="sm" icon="plus" wire:click="addDocument('{{ $suggestion }}')">{{ $suggestion }}</flux:button>
                        @endforeach
                        <flux:button size="sm" icon="plus" wire:click="addDocument">{{ __('Dokumen lain') }}</flux:button>
                    </div>
                @endif
            </fieldset>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
