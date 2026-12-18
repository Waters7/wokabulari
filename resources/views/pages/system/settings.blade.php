<?php

use App\Actions\Dorm\ConfirmDormAttendance;
use App\Http\Requests\SettingsRequest;
use App\Jobs\CreateBackup;
use App\Services\SettingService;
use App\Services\System\BackupService;
use App\Services\System\StorageUsage;
use Flux\Flux;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Pengaturan sistem')] class extends Component {
    /** Nilai disimpan bersarang (attendance → late_after) agar cocok dengan wire:model. */
    public array $values = [];

    public function mount(SettingService $settings): void
    {
        $this->values = Arr::undot(Arr::only($settings->all(), array_keys(config('wokabulari.settings'))));
    }

    public function save(SettingService $settings, ConfirmDormAttendance $confirm): void
    {
        $wasAuto = (bool) $settings->get('dorm.auto_confirm');
        $flat = Arr::dot($this->values);
        // Array (jenis izin) jangan dipecah per indeks.
        $flat = collect($flat)->reject(fn ($v, $k) => str_starts_with($k, 'exit.guardian_required_types.'))->all();
        $flat['exit.guardian_required_types'] = array_values($this->values['exit']['guardian_required_types'] ?? []);

        $this->resetErrorBag();
        $validator = Validator::make($this->values, SettingsRequest::rulesFor());
        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn ($m, $k) => ["values.{$k}" => $m])->all());
        }

        foreach (['session.validate_location', 'session.documentation_required', 'dorm.notify_guardian_absent', 'dorm.auto_confirm', 'leader.weekly_email'] as $bool) {
            $flat[$bool] = (bool) ($flat[$bool] ?? false);
        }
        foreach (['attendance.default_radius_m', 'attendance.max_gps_accuracy_m', 'session.code_duration_minutes', 'exit.max_per_week', 'exit.min_hours_before', 'files.max_upload_mb', 'retention.selfie_days_after_batch'] as $int) {
            $flat[$int] = (int) $flat[$int];
        }
        foreach (['attendance.face_threshold', 'grade.threshold_a', 'grade.threshold_b', 'grade.threshold_c'] as $float) {
            $flat[$float] = (float) $flat[$float];
        }

        $settings->setMany(Arr::only($flat, array_keys(config('wokabulari.settings'))));

        // Baru dinyalakan: absen mandiri yang masih menunggu ikut dikonfirmasi.
        $confirmed = ! $wasAuto && $flat['dorm.auto_confirm'] ? $confirm->autoConfirmPending() : 0;
        if ($wasAuto !== $flat['dorm.auto_confirm']) {
            activity('asrama')->causedBy(auth()->user())->withProperties(['otomatis' => $flat['dorm.auto_confirm'], 'dikonfirmasi' => $confirmed])
                ->log($flat['dorm.auto_confirm'] ? __('Menyalakan konfirmasi otomatis absen asrama') : __('Mematikan konfirmasi otomatis absen asrama'));
        }

        Flux::toast(variant: 'success', text: __('Pengaturan tersimpan.').($confirmed ? ' '.__(':count absen asrama yang menunggu ikut dikonfirmasi otomatis.', ['count' => $confirmed]) : ''));
    }

    public function refreshStorage(StorageUsage $usage): void
    {
        $usage->summary(fresh: true);
        Flux::toast(text: __('Pemakaian penyimpanan diperbarui.'));
    }

    /** Cadangan dibuat di antrean; hasilnya muncul di daftar & notifikasi. */
    public function backupNow(BackupService $backups): void
    {
        abort_unless(auth()->user()->can('setting.manage'), 403);

        if ($backups->busy()) {
            Flux::toast(variant: 'warning', text: __('Cadangan sedang dibuat. Tunggu sampai selesai.'));

            return;
        }

        $token = (string) Str::uuid();
        $backups->setStatus(['state' => 'queued', 'token' => $token, 'queued_at' => now()->toIso8601String(), 'by' => auth()->user()->name]);
        CreateBackup::dispatch($token, auth()->id());

        Flux::toast(variant: 'success', text: __('Cadangan sedang dibuat. Anda akan diberi tahu saat siap diunduh.'));
    }

    public function deleteBackup(string $name, BackupService $backups): void
    {
        abort_unless(auth()->user()->can('setting.manage'), 403);

        try {
            $backups->delete($name);
        } catch (\InvalidArgumentException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        activity('sistem')->causedBy(auth()->user())->withProperties(['berkas' => $name])->log('Menghapus cadangan');
        app(StorageUsage::class)->summary(fresh: true);
        Flux::toast(text: __('Cadangan dihapus.'));
    }

    public function with(StorageUsage $usage, BackupService $backups): array
    {
        return [
            'storage' => $usage->summary(),
            'backups' => $backups->list(),
            'backupStatus' => $backups->status(),
            'backupBusy' => $backups->busy(),
        ];
    }
}; ?>

<div>
    <x-page-header :title="__('Pengaturan sistem')" :subtitle="__('Nilai yang memengaruhi absen, sesi, asrama, penilaian, dan retensi data.')" />

    @unless (config('wokabulari.face_verification_enabled') && config('wokabulari.geofence_enabled'))
        <flux:callout icon="exclamation-triangle" color="red" class="mb-4 [overflow-wrap:anywhere]"
                      :heading="__('Verifikasi wajah atau geofence sedang nonaktif')"
                      :text="__('FACE_VERIFICATION_ENABLED/GEOFENCE_ENABLED bernilai false di .env. Wajib true di produksi.')" />
    @endunless

    @php($disk = $storage['disk'])
    <x-card :title="__('Penyimpanan & cadangan')" class="mb-4" data-test="storage-panel">
        <div @if ($backupBusy) wire:poll.5s @endif class="space-y-4">
            @if ($disk)
                <div>
                    <div class="mb-1 flex flex-wrap items-baseline justify-between gap-2 text-sm">
                        <span class="font-semibold">{{ __('Disk VPS') }}</span>
                        <span class="tabular-nums text-hutan/70 dark:text-santan/70">
                            {{ __(':value dari :value_b terpakai · sisa :value_c', ['value' => StorageUsage::format($disk['used']), 'value_b' => StorageUsage::format($disk['total']), 'value_c' => StorageUsage::format($disk['free'])]) }}
                        </span>
                    </div>
                    @php($low = $disk['free'] / $disk['total'] * 100 < StorageUsage::LOW_FREE_PERCENT)
                    <div class="h-3 overflow-hidden rounded-full bg-zinc-100 dark:bg-hutan-800" role="progressbar" aria-valuenow="{{ $disk['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Pemakaian disk VPS') }}">
                        <div @class(['h-full rounded-full', 'bg-rica' => $low, 'bg-woka' => ! $low]) style="width: {{ min(100, $disk['percent']) }}%"></div>
                    </div>
                    @if ($low)
                        <p class="mt-1 text-xs font-semibold text-rica">{{ __('Sisa disk di bawah :value%. Unduh lalu hapus cadangan lama, atau tambah kapasitas VPS.', ['value' => StorageUsage::LOW_FREE_PERCENT]) }}</p>
                    @endif
                </div>
            @else
                <p class="text-sm text-hutan/60 dark:text-santan/60">{{ __('Kapasitas disk VPS tidak terbaca di server ini.') }}</p>
            @endif

            <div>
                <p class="mb-1 text-sm font-semibold">{{ __('Dipakai Wokabulari: :value', ['value' => StorageUsage::format($storage['total'])]) }}
                    @if ($disk) <span class="font-normal text-hutan/60 dark:text-santan/60">{{ __('(:count% disk)', ['count' => angka($storage['total'] / $disk['total'] * 100, 1)]) }}</span> @endif
                </p>
                <ul class="divide-y divide-zinc-100 text-sm dark:divide-hutan-800">
                    @foreach ($storage['parts'] as $key => $part)
                        <li class="flex items-center justify-between gap-3 py-1.5" wire:key="sp-{{ $key }}">
                            <span class="min-w-0 text-hutan/70 dark:text-santan/70">{{ $part['label'] }}</span>
                            <span class="shrink-0 font-semibold tabular-nums">{{ StorageUsage::format($part['bytes']) }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-1 text-xs text-hutan/50 dark:text-santan/50">{{ __('Diukur :date WITA. Image Docker & cadangan harian di luar aplikasi (/opt/backup) tidak termasuk.', ['date' => tanggal_jam(\Illuminate\Support\Carbon::parse($storage['measured_at']))]) }}</p>
            </div>

            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" icon="arrow-path" wire:click="refreshStorage">{{ __('Perbarui') }}</flux:button>
                <flux:button size="sm" variant="primary" icon="archive-box-arrow-down" wire:click="backupNow" :disabled="$backupBusy">
                    {{ $backupBusy ? __('Cadangan sedang dibuat…') : __('Buat cadangan sekarang') }}
                </flux:button>
            </div>

            @if (($backupStatus['state'] ?? null) === 'failed')
                <flux:callout icon="exclamation-triangle" color="red" :text="__('Cadangan terakhir gagal: :value', ['value' => ($backupStatus['message'] ?? '')])" />
            @endif

            <div>
                <p class="mb-1 text-sm font-semibold">{{ __('Cadangan tersimpan (maks. :value terbaru)', ['value' => BackupService::KEEP]) }}</p>
                @forelse ($backups as $backup)
                    <div class="flex items-center justify-between gap-2 border-t border-zinc-100 py-2 text-sm first:border-0 dark:border-hutan-800" wire:key="bk-{{ $backup['name'] }}">
                        <div class="min-w-0">
                            <p class="truncate font-semibold">{{ $backup['name'] }}</p>
                            <p class="text-xs text-hutan/60 dark:text-santan/60">{{ tanggal_jam($backup['created_at']) }} · {{ StorageUsage::format($backup['size']) }}</p>
                        </div>
                        <div class="flex shrink-0">
                            <flux:button size="sm" variant="ghost" icon="arrow-down-tray" :href="route('system.backups.download', $backup['name'])" :aria-label="__('Unduh')" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteBackup('{{ $backup['name'] }}')" wire:confirm="{{ __('Hapus cadangan ini?') }}" :aria-label="__('Hapus')" />
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-hutan/60 dark:text-santan/60">{{ __('Belum ada cadangan dari aplikasi.') }}</p>
                @endforelse
                <p class="mt-2 text-xs text-hutan/50 dark:text-santan/50">{{ __('Berisi database & berkas pribadi peserta. Unduh dan simpan di luar server (mis. drive terenkripsi); cadangan di server yang sama bukan cadangan sesungguhnya.') }}</p>
            </div>
        </div>
    </x-card>

    <form wire:submit="save" class="space-y-4">
        <div class="grid gap-4 lg:grid-cols-2">
            <x-card :title="__('Absen harian')">
                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:input wire:model="values.attendance.default_radius_m" type="number" :label="__('Radius bawaan (m)')" />
                    <flux:input wire:model="values.attendance.max_gps_accuracy_m" type="number" :label="__('Akurasi GPS maks. (m)')" />
                    <flux:input wire:model="values.attendance.face_threshold" type="number" step="0.01" :label="__('Ambang kemiripan wajah')" :description="__('Jarak Euclidean; makin kecil makin ketat (bawaan 0,5).')" />
                    <flux:input wire:model="values.attendance.open_from" type="time" :label="__('Absen dibuka (bawaan)')" :description="__('Dipakai bila angkatan belum mengatur jadwal absennya sendiri (Master → Angkatan).')" />
                    <flux:input wire:model="values.attendance.late_after" type="time" :label="__('Batas terlambat (bawaan)')" />
                </div>
            </x-card>

            <x-card :title="__('Sesi & kode kehadiran')">
                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:input wire:model="values.session.code_duration_minutes" type="number" :label="__('Durasi kode (menit)')" />
                    <flux:switch wire:model="values.session.validate_location" :label="__('Validasi lokasi saat input kode')" />
                    <flux:switch wire:model="values.session.documentation_required" :label="__('Wajib dokumentasi kelas')" :description="__('Pengajar mengambil foto kamera atau mengunggah file dokumentasi saat mulai dan akhir sesi.')" />
                    <flux:input wire:model="values.session.documentation_from" type="date" :label="__('Wajib dokumentasi mulai tanggal')" :description="__('Berlaku untuk sesi pada tanggal ini dan seterusnya.')" />
                </div>
            </x-card>

            <x-card :title="__('Asrama')">
                <div class="grid gap-3 sm:grid-cols-3">
                    <flux:input wire:model="values.dorm.check_window_start" type="time" :label="__('Absen malam mulai')" />
                    <flux:input wire:model="values.dorm.check_window_end" type="time" :label="__('Absen malam selesai')" />
                    <flux:input wire:model="values.dorm.curfew" type="time" :label="__('Jam malam')" />
                    <flux:input wire:model="values.dorm.late_until" type="time" :label="__('Absen terlambat s.d.')" :description="__('Setelah jendela absen, absen masih bisa sampai jam ini dan tercatat terlambat.')" />
                </div>
                <flux:switch class="mt-3" wire:model="values.dorm.notify_guardian_absent" :label="__('Kabari wali bila anak belum absen asrama')" />
                <flux:switch class="mt-3" wire:model="values.dorm.auto_confirm" :label="__('Konfirmasi otomatis absen asrama')"
                             :description="__('Aktif: absen malam mandiri yang lolos verifikasi wajah & lokasi langsung terkonfirmasi. Mati: pengelola asrama mengonfirmasi manual.')" />
            </x-card>

            <x-card :title="__('Izin keluar asrama')">
                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:input wire:model="values.exit.max_per_week" type="number" :label="__('Maks. pengajuan per minggu')" />
                    <flux:input wire:model="values.exit.min_hours_before" type="number" :label="__('Minimal jam sebelum keluar')" />
                </div>
                <flux:checkbox.group class="mt-3" wire:model="values.exit.guardian_required_types" :label="__('Wajib persetujuan wali')">
                    <flux:checkbox value="temporary" :label="__('Keluar sementara')" />
                    <flux:checkbox value="home_visit" :label="__('Pulang ke rumah')" />
                    <flux:checkbox value="overnight" :label="__('Menginap')" />
                </flux:checkbox.group>
            </x-card>

            <x-card :title="__('Penilaian')">
                <div class="grid grid-cols-3 gap-3">
                    <flux:input wire:model="values.grade.threshold_a" type="number" label="A ≥" />
                    <flux:input wire:model="values.grade.threshold_b" type="number" label="B ≥" />
                    <flux:input wire:model="values.grade.threshold_c" type="number" label="C ≥" />
                </div>
                <flux:text class="mt-2 text-xs">{{ __('Di bawah batas C mendapat predikat D.') }}</flux:text>
            </x-card>

            <x-card :title="__('Berkas, retensi & program')">
                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:input wire:model="values.files.max_upload_mb" type="number" :label="__('Batas unggah (MB)')" />
                    <flux:input wire:model="values.retention.selfie_days_after_batch" type="number" :label="__('Hapus selfie (hari setelah angkatan)')" />
                    <flux:input wire:model="values.program.name" :label="__('Nama program')" class="sm:col-span-2" />
                    <flux:input wire:model="values.program.organizer" :label="__('Penyelenggara')" class="sm:col-span-2" />
                    <flux:input wire:model="values.program.dorm_contact" :label="__('Kontak pengelola asrama')" type="tel" />
                </div>
                <flux:switch class="mt-3" wire:model="values.leader.weekly_email" :label="__('Email ringkasan mingguan ke pimpinan')" />
            </x-card>
        </div>

        <div class="sticky bottom-20 flex justify-end lg:bottom-4">
            <flux:button type="submit" variant="primary" icon="check">{{ __('Simpan pengaturan') }}</flux:button>
        </div>
    </form>
</div>
