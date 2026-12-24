<?php

use App\Actions\Batches\ArchiveBatch;
use App\Http\Requests\BatchRequest;
use App\Livewire\Concerns\WithCrudModal;
use App\Models\Batch;
use App\Services\BatchChecklist;
use App\Support\AttendanceSchedule;
use App\Support\BatchArchive;
use Flux\Flux;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Angkatan')] class extends Component {
    use WithCrudModal;

    protected function modelClass(): string
    {
        return Batch::class;
    }

    public bool $showArchive = false;

    public ?int $archivingId = null;

    public string $leftDormOn = '';

    /** Ringkasan sebelum mengarsipkan: apa yang masih terbuka dan apa yang akan berubah. */
    public function openArchive(int $id): void
    {
        $batch = Batch::findOrFail($id);
        $this->authorize('archive', $batch);
        $this->resetValidation();
        $this->archivingId = $id;
        $this->leftDormOn = BatchArchive::startDate($id)->toDateString();
        $this->showArchive = true;
    }

    public function archive(ArchiveBatch $archive): void
    {
        $batch = Batch::findOrFail($this->archivingId);
        $this->authorize('archive', $batch);
        $this->validate(['leftDormOn' => ['required', 'date', 'after_or_equal:'.$batch->start_date->toDateString(), 'before_or_equal:today']], [], ['leftDormOn' => __('tanggal keluar asrama')]);

        try {
            $result = $archive->handle($batch, auth()->user(), $this->leftDormOn);
        } catch (\InvalidArgumentException $e) {
            $this->addError('leftDormOn', $e->getMessage());

            return;
        }

        $this->showArchive = false;
        Flux::toast(variant: 'success', text: __(':name diarsipkan. :rooms penghuni dicatat keluar asrama.', ['name' => $batch->name, 'rooms' => $result['rooms']]));
    }

    /** Buka kembali arsip, mis. untuk memperbaiki nilai. Penempatan kamar tidak dikembalikan. */
    public function reopen(int $id): void
    {
        $batch = Batch::findOrFail($id);
        $this->authorize('update', $batch);
        $batch->update(['is_active' => true]);
        Flux::toast(variant: 'success', text: __(':name aktif kembali dan bisa diubah.', ['name' => $batch->name]));
    }

    protected function defaults(): array
    {
        return [
            'name' => '',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addWeeks(12)->toDateString(),
            'attendance_target' => 80,
            'passing_score' => 70,
            ...$this->scheduleForm(AttendanceSchedule::forBatch(null)),
        ];
    }

    /** @return array<string, mixed> */
    protected function scheduleForm(AttendanceSchedule $schedule): array
    {
        return [
            'attendance_days' => array_map('strval', $schedule->days),
            'attendance_opens_at' => $schedule->opensAt,
            'attendance_late_after' => $schedule->lateAfter,
            'attendance_closes_at' => $schedule->closesAt ?? '',
        ];
    }

    protected function fillFrom(Model $model): array
    {
        return [
            'name' => $model->name,
            'start_date' => $model->start_date?->toDateString(),
            'end_date' => $model->end_date?->toDateString(),
            'attendance_target' => $model->attendance_target,
            'passing_score' => $model->passing_score,
            ...$this->scheduleForm($model->attendanceSchedule()),
        ];
    }

    protected function persist(array $data, ?Model $model): void
    {
        $data['attendance_days'] = collect($data['attendance_days'])->map(fn ($day) => (int) $day)->sort()->values()->all();
        $data['attendance_closes_at'] = filled($data['attendance_closes_at'] ?? null) ? $data['attendance_closes_at'] : null;

        ($model ?? new Batch)->fill($data)->save();
    }

    protected function formRules(): array
    {
        return BatchRequest::rulesFor();
    }

    protected function labels(): array
    {
        return [
            'name' => __('nama angkatan'), 'attendance_target' => __('target kehadiran'), 'passing_score' => __('nilai minimal lulus'),
            'attendance_days' => __('hari absen'), 'attendance_opens_at' => __('jam dibuka'),
            'attendance_late_after' => __('batas tepat waktu'), 'attendance_closes_at' => __('jam ditutup'),
        ];
    }

    protected function deleteBlockedReason(Model $model): ?string
    {
        return $model->classrooms()->exists() ? __('Angkatan masih memiliki kelas.') : null;
    }

    public function with(BatchChecklist $checklist): array
    {
        $archiving = $this->showArchive ? Batch::query()->find($this->archivingId) : null;

        return [
            'archiving' => $archiving,
            'openItems' => $archiving ? $checklist->open($archiving) : [],
            'residentCount' => $archiving ? $checklist->residents($archiving) : 0,
            'batches' => Batch::query()
                ->withCount('classrooms')
                ->when($this->search, fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
                ->orderByDesc('start_date')
                ->paginate(15),
        ];
    }
}; ?>

<div>
    <x-page-header :title="__('Angkatan')" :subtitle="__('Periode program, target kehadiran, dan nilai minimal lulus.')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="create">{{ __('Angkatan baru') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    <flux:input wire:model.live.debounce.400ms="search" icon="magnifying-glass" :placeholder="__('Cari angkatan…')" class="mb-4 max-w-sm" />

    @if ($batches->isEmpty())
        <x-empty-state :title="__('Belum ada angkatan')" :description="__('Buat angkatan pertama untuk mulai menyusun kelas.')" />
    @else
        <div class="table-scroll">
            <table>
                <thead>
                    <tr><th>{{ __('Nama') }}</th><th>{{ __('Periode') }}</th><th>{{ __('Absen harian') }}</th><th>{{ __('Target hadir') }}</th><th>{{ __('Nilai lulus') }}</th><th>{{ __('Kelas') }}</th><th>{{ __('Status') }}</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach ($batches as $batch)
                        <tr wire:key="batch-{{ $batch->id }}">
                            <td class="font-semibold">{{ $batch->name }}</td>
                            <td>{{ tanggal($batch->start_date) }} – {{ tanggal($batch->end_date) }}</td>
                            @php($schedule = $batch->attendanceSchedule())
                            <td class="min-w-40 text-sm">{{ $schedule->daysLabel() }}<span class="block text-xs text-hutan/60 dark:text-santan/60">{{ $schedule->hoursLabel() }}</span></td>
                            <td>{{ $batch->attendance_target }}%</td>
                            <td>{{ angka($batch->passing_score) }}</td>
                            <td>{{ $batch->classrooms_count }}</td>
                            <td>
                                <flux:badge :color="$batch->is_active ? 'green' : 'zinc'" size="sm">{{ $batch->is_active ? __('Aktif') : __('Arsip') }}</flux:badge>
                            </td>
                            <td class="whitespace-nowrap text-end">
                                @if ($batch->isArchived())
                                    <x-confirm-button action="reopen({{ $batch->id }})" :label="__('Aktifkan lagi')" icon="arrow-uturn-left" variant="filled" :title="__('Aktifkan lagi :name?', ['name' => $batch->name])"
                                                      :message="__('Datanya bisa diubah lagi sampai diarsipkan kembali. Peserta yang sudah dicatat keluar asrama tidak kembali ke kamarnya.')" :confirmLabel="__('Aktifkan lagi')" data-test="batch-reopen" />
                                @else
                                    <flux:button size="sm" variant="ghost" icon="archive-box" wire:click="openArchive({{ $batch->id }})" :aria-label="__('Arsipkan :name', ['name' => $batch->name])" data-test="batch-archive">{{ __('Arsipkan') }}</flux:button>
                                @endif
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $batch->id }})" :aria-label="__('Ubah')" />
                                <x-confirm-button action="delete({{ $batch->id }})" :title="__('Hapus angkatan :name?', ['name' => $batch->name])" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $batches->links() }}</div>
    @endif

    <flux:modal wire:model.self="showArchive" class="w-full max-w-lg">
        @if ($archiving)
            <form wire:submit="archive" class="space-y-4" data-test="archive-form">
                <div>
                    <flux:heading size="lg">{{ __('Arsipkan :name', ['name' => $archiving->name]) }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Semua data tetap tersimpan dan bisa dibuka lewat pilihan Arsip di tiap halaman. Akun peserta tetap bisa masuk untuk melihat nilai dan riwayatnya.') }}</flux:text>
                </div>

                @if ($openItems)
                    <div class="rounded-2xl border border-kunyit bg-kunyit-50 p-4 dark:bg-hutan-900" data-test="archive-open-items">
                        <p class="font-semibold">{{ __('Masih terbuka') }}</p>
                        <p class="mt-0.5 text-sm text-hutan/70 dark:text-santan/70">{{ __('Sebaiknya diselesaikan dulu. Setelah diarsipkan, sesi, nilai, tugas, dan quiz tidak bisa diubah kecuali angkatan diaktifkan lagi.') }}</p>
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach ($openItems as $item)
                                <li class="flex justify-between gap-3" wire:key="oi-{{ $loop->index }}">
                                    <span>{{ $item['label'] }}</span>
                                    <span class="font-semibold tabular-nums">{{ angka($item['count']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <flux:input wire:model="leftDormOn" type="date" :label="__('Peserta keluar asrama tanggal')" :max="today()->toDateString()" required
                            :description="__(':count peserta masih tercatat di kamar. Mereka dicatat keluar pada tanggal ini, kamarnya kosong untuk angkatan berikutnya, dan pengingat absen malam berhenti. Catatan malam otomatis sejak tanggal ini dihapus.', ['count' => $residentCount])" />

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" icon="archive-box">{{ __('Arsipkan') }}</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>

    <flux:modal wire:model.self="showForm" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Ubah angkatan') : __('Angkatan baru') }}</flux:heading>

            <flux:input wire:model="form.name" :label="__('Nama angkatan')" :placeholder="__('Angkatan 1 2026')" required />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.start_date" type="date" :label="__('Tanggal mulai')" required />
                <flux:input wire:model="form.end_date" type="date" :label="__('Tanggal selesai')" required />
                <flux:input wire:model="form.attendance_target" type="number" min="1" max="100" :label="__('Target kehadiran (%)')" required />
                <flux:input wire:model="form.passing_score" type="number" step="0.01" min="0" max="100" :label="__('Nilai minimal lulus')" required />
            </div>
            <fieldset class="space-y-3 rounded-2xl border border-woka-100 p-4 dark:border-hutan-800">
                <legend class="px-1 text-sm font-semibold">{{ __('Absen harian (daily check-in)') }}</legend>
                <flux:checkbox.group wire:model="form.attendance_days" :label="__('Hari absen')" :description="__('Di luar hari ini peserta tidak perlu dan tidak bisa absen harian.')">
                    <div class="grid grid-cols-4 gap-2 sm:grid-cols-7">
                        @foreach (AttendanceSchedule::DAYS as $number => $day)
                            <flux:checkbox :value="(string) $number" :label="mb_substr(__($day), 0, 3)" />
                        @endforeach
                    </div>
                </flux:checkbox.group>
                <flux:error name="form.attendance_days" />
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <flux:input wire:model="form.attendance_opens_at" type="time" :label="__('Dibuka')" required />
                    <flux:input wire:model="form.attendance_late_after" type="time" :label="__('Tepat waktu s.d.')" required />
                    <flux:input wire:model="form.attendance_closes_at" type="time" :label="__('Ditutup (opsional)')"
                                :description="__('Kosong: tetap bisa absen (terlambat) sampai akhir hari.')" />
                </div>
            </fieldset>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
