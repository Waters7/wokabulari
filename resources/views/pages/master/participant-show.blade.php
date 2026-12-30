<?php

use App\Models\User;
use App\Support\Phone;
use Flux\Flux;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profil peserta')] class extends Component {
    public User $user;

    public function mount(User $user): void
    {
        abort_unless($user->isParticipant(), 404);
        $this->authorize('view', $user);
        $this->user = $user->load(['profile', 'classrooms.language', 'classrooms.batch', 'currentRoomAssignment.room.dormitory']);
    }

    public function resetFace(): void
    {
        $this->authorize('manageFace', $this->user);

        $profile = $this->user->profile;
        if ($profile?->face_reference_path) {
            Storage::disk('private')->delete($profile->face_reference_path);
        }
        $profile?->update(['face_descriptor' => null, 'face_reference_path' => null, 'face_enrolled_at' => null]);

        activity('peserta')->causedBy(auth()->user())->performedOn($this->user)->log('Mengatur ulang wajah referensi');
        Flux::toast(text: __('Wajah referensi dihapus. Peserta perlu mendaftarkan ulang.'));
    }

    public function with(): array
    {
        return [
            'canSeeHealth' => auth()->user()->can('health.view-detail') || auth()->user()->can('participant.manage'),
            'canManage' => auth()->user()->can('update', $this->user),
            'sections' => collect(['partials.participant-360'])->filter(fn ($view) => view()->exists($view)),
        ];
    }
}; ?>

<div>
    <x-page-header :title="$user->name" :back="route('master.participants')" :subtitle="$user->profile?->school_name" />

    <div class="grid gap-4 lg:grid-cols-3">
        <x-card :title="__('Data diri')">
            <div class="mb-4 flex items-center gap-3">
                <flux:avatar size="lg" :name="$user->name" :initials="$user->initials()" :src="$user->photo_url" />
                <div>
                    <p class="font-semibold">{{ $user->name }}</p>
                    <p class="text-sm text-hutan/60 dark:text-santan/60">{{ $user->classrooms->first()?->label() ?? __('Belum punya kelas') }}</p>
                </div>
            </div>
            <dl class="space-y-2 text-sm">
                @foreach ([
                    'No. HP' => Phone::display($user->phone),
                    'NIS' => $user->username ?? '–',
                    'Email' => $user->email ?? '–',
                    'Jenis kelamin' => $user->profile?->gender?->label() ?? '–',
                    'Tempat, tanggal lahir' => collect([$user->profile?->birth_place, $user->profile?->birth_date ? tanggal($user->profile->birth_date) : null])->filter()->join(', ') ?: '–',
                    'Alamat' => $user->profile?->address ?: '–',
                    'Kelas · jurusan' => collect([$user->profile?->school_grade ? __($user->profile->school_grade) : null, $user->profile?->major])->filter()->join(' · ') ?: '–',
                    'Ukuran baju' => $user->profile?->shirt_size ?? '–',
                    'Biodata' => __(':percent% lengkap', ['percent' => $user->profile?->biodataCompletion() ?? 0]),
                    'Asrama' => $user->profile?->lives_in_dorm === false
                        ? __('Tidak tinggal di asrama')
                        : ($user->currentRoomAssignment ? __(':dormitory · Kamar :number', ['dormitory' => $user->currentRoomAssignment->room->dormitory->name, 'number' => $user->currentRoomAssignment->room->number]) : __('Belum dapat kamar')),
                    'Kontak darurat' => trim(($user->profile?->emergency_contact_name ?? '–').' '.($user->profile?->emergency_contact_phone ? '('.Phone::display($user->profile->emergency_contact_phone).')' : '')),
                    'Orang tua/wali' => $user->profile?->hasGuardianContact()
                        ? trim(($user->profile->guardian_name ?? '–').($user->profile->guardian_relationship ? ' · '.$user->profile->guardian_relationship->label() : '').' ('.Phone::display($user->profile->guardian_phone).')')
                        : __('Belum diisi'),
                    'Target ujian' => trim(($user->profile?->target_exam ?? '–').' '.($user->profile?->target_score ?? '')),
                    'Login terakhir' => $user->last_login_at ? tanggal_jam($user->last_login_at) : __('Belum pernah'),
                ] as $label => $value)
                    <div class="flex justify-between gap-3"><dt class="text-hutan/60 dark:text-santan/60">{{ __($label) }}</dt><dd class="text-end font-semibold">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </x-card>

        <div class="space-y-4">
            <x-card :title="__('Wajah referensi')">
                @if ($user->profile?->face_enrolled_at)
                    <flux:callout icon="face-smile" color="green" :heading="__('Sudah terdaftar')" :text="__('Didaftarkan :face_enrolled_at', ['face_enrolled_at' => tanggal_jam($user->profile->face_enrolled_at)])" />
                    @if ($canManage)
                        <div class="mt-3">
                            <x-confirm-button action="resetFace" :label="__('Daftarkan ulang')" icon="arrow-path" variant="filled" :title="__('Hapus wajah referensi?')" :message="__('Peserta harus mendaftarkan wajah lagi sebelum bisa absen.')" :confirmLabel="__('Hapus')" />
                        </div>
                    @endif
                @else
                    <flux:callout icon="exclamation-triangle" color="amber" :heading="__('Belum terdaftar')" :text="__('Peserta mendaftarkan wajah sendiri dari menu Profil → Wajah referensi saat login.')" />
                @endif
            </x-card>

            <x-card :title="__('Kesehatan')">
                <dl class="space-y-2 text-sm">
                    <div><dt class="text-hutan/60 dark:text-santan/60">{{ __('Alergi / pantangan') }}</dt><dd class="font-semibold">{{ $user->profile?->allergies ?: __('Tidak ada') }}</dd></div>
                    @if ($canSeeHealth)
                        <div><dt class="text-hutan/60 dark:text-santan/60">{{ __('Golongan darah') }}</dt><dd class="font-semibold">{{ $user->profile?->blood_type ? __($user->profile->blood_type) : '–' }}</dd></div>
                        <div><dt class="text-hutan/60 dark:text-santan/60">{{ __('Riwayat penyakit') }}</dt><dd class="font-semibold">{{ $user->profile?->medical_history ?: __('Tidak ada') }}</dd></div>
                    @else
                        <flux:text class="text-xs">{{ __('Riwayat penyakit hanya untuk petugas kesehatan/asrama.') }}</flux:text>
                    @endif
                </dl>
            </x-card>
        </div>

        <div class="space-y-4">
            <x-card :title="__('Akun')">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-hutan/60 dark:text-santan/60">{{ __('Status') }}</dt><dd>{!! $user->is_active ? '<span class="font-semibold text-woka">'.e(__('Aktif')).'</span>' : '<span class="font-semibold text-rica">'.e(__('Nonaktif')).'</span>' !!}</dd></div>
                    <div class="flex justify-between"><dt class="text-hutan/60 dark:text-santan/60">{{ __('Kata sandi') }}</dt><dd class="font-semibold">{{ $user->must_change_password ? __('Masih sandi awal') : __('Sudah diganti') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-hutan/60 dark:text-santan/60">{{ __('Persetujuan data') }}</dt><dd class="font-semibold">{{ $user->consented_at ? tanggal($user->consented_at) : __('Belum') }}</dd></div>
                </dl>
            </x-card>
        </div>
    </div>

    @foreach ($sections as $section)
        @include($section, ['user' => $user])
    @endforeach
</div>
