<?php

use App\Actions\Registrations\DeleteRegistration;
use App\Actions\Registrations\EnrollRegistration;
use App\Actions\Registrations\ReviewRegistration;
use App\Enums\RegistrationStatus;
use App\Models\Classroom;
use App\Models\Registration;
use App\Support\Phone;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Data satu pendaftar: keputusan seleksi, lalu akun peserta.
 */
new #[Title('Data pendaftar')] class extends Component {
    public Registration $registration;

    public string $note = '';

    public string $classroom_id = '';

    public bool $lives_in_dorm = false;

    public function mount(Registration $registration): void
    {
        $this->authorize('view', $registration);
        $this->registration = $registration;
        $this->note = (string) $registration->review_note;
    }

    public function accept(ReviewRegistration $review): void
    {
        $this->decide($review, RegistrationStatus::Accepted, __('Pendaftar diterima. Lanjutkan dengan membuat akunnya.'));
    }

    public function reject(ReviewRegistration $review): void
    {
        $this->decide($review, RegistrationStatus::Rejected, __('Pendaftar ditandai belum diterima.'));
    }

    public function reopen(ReviewRegistration $review): void
    {
        $this->decide($review, RegistrationStatus::Submitted, __('Pendaftar dikembalikan ke menunggu seleksi.'));
    }

    protected function decide(ReviewRegistration $review, RegistrationStatus $status, string $message): void
    {
        $this->authorize('update', $this->registration);
        $this->validate(['note' => ['nullable', 'string', 'max:500']], [], ['note' => __('catatan')]);

        try {
            $review->handle($this->registration->refresh(), $status, auth()->user(), $this->note);
        } catch (\InvalidArgumentException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: $message);
    }

    public function enroll(EnrollRegistration $enroll): void
    {
        $this->authorize('update', $this->registration);
        $this->validate(['classroom_id' => ['required', 'exists:classrooms,id']], [], ['classroom_id' => __('kelas')]);

        try {
            $result = $enroll->handle($this->registration, Classroom::query()->findOrFail((int) $this->classroom_id), $this->lives_in_dorm, auth()->user());
        } catch (\InvalidArgumentException $e) {
            $this->addError('classroom_id', $e->getMessage());

            return;
        }

        $this->registration->refresh();
        Flux::toast(variant: 'success', text: match (true) {
            ! $result['created'] => __('Peserta lama dengan No. HP ini ditempatkan di kelas.'),
            $result['email_taken'] => __('Akun dibuat tanpa email karena emailnya sudah dipakai akun lain.'),
            default => __('Akun peserta dibuat.'),
        });
    }

    public function delete(DeleteRegistration $delete): void
    {
        $this->authorize('delete', $this->registration);
        $period = $this->registration->registration_period_id;
        $delete->handle($this->registration);

        Flux::toast(variant: 'success', text: __('Data pendaftar dihapus.'));
        $this->redirectRoute('master.registrations', ['periode' => $period], navigate: true);
    }

    public function with(): array
    {
        $this->registration->loadMissing(['period', 'language', 'documents', 'reviewer', 'user.classrooms']);

        return [
            'canManage' => auth()->user()->can('update', $this->registration),
            'canDelete' => auth()->user()->can('delete', $this->registration),
            'classrooms' => Classroom::query()->with(['batch', 'language'])->where('language_id', $this->registration->language_id)
                ->whereHas('batch', fn ($query) => $query->where('is_active', true)->whereDate('end_date', '>=', today()))->orderBy('name')->get(),
        ];
    }
}; ?>

<div>
    <x-page-header :title="$registration->name" :back="route('master.registrations', ['periode' => $registration->registration_period_id])"
                   :subtitle="__(':period, mendaftar :date', ['period' => $registration->period->name, 'date' => tanggal_jam($registration->created_at)])" />

    <div class="grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start">
        <div class="space-y-4">
            <x-card :title="__('Data pendaftar')">
                <dl class="divide-y divide-woka-100 text-sm dark:divide-hutan-800">
                    @foreach ([
                        __('Kode pendaftaran') => $registration->code,
                        __('Kelas bahasa') => $registration->language->label(),
                        __('Pengalaman belajar') => $registration->language_level->label(),
                        __('No. HP') => Phone::display($registration->phone),
                        __('Email') => $registration->email ?? '–',
                        __('Jenis kelamin') => $registration->gender->label(),
                        __('Tanggal lahir') => __(':date (:age tahun)', ['date' => tanggal($registration->birth_date), 'age' => $registration->age()]),
                        __('Asal') => $registration->school_name,
                        __('Jurusan atau bidang') => $registration->major ?? '–',
                    ] as $label => $value)
                        <div class="flex justify-between gap-4 py-2.5"><dt class="shrink-0 text-hutan/70 dark:text-santan/70">{{ $label }}</dt><dd class="min-w-0 break-words text-end font-semibold">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                @if ($registration->motivation)
                    <h3 class="mt-4 text-sm text-hutan/70 dark:text-santan/70">{{ __('Alasan mendaftar') }}</h3>
                    <p class="mt-1 whitespace-pre-line break-words">{{ $registration->motivation }}</p>
                @endif
                <div class="mt-4 flex flex-wrap gap-2">
                    <flux:button icon="chat-bubble-left-right" :href="'https://wa.me/'.$registration->phone" target="_blank" rel="noopener noreferrer">{{ __('WhatsApp') }}</flux:button>
                    <flux:button icon="phone" :href="Phone::telLink($registration->phone)">{{ __('Telepon') }}</flux:button>
                </div>
            </x-card>

            @if ($registration->guardian_name)
                <x-card :title="__('Orang tua atau wali')" data-test="guardian-card">
                    <p class="font-semibold">{{ $registration->guardian_name }} ({{ $registration->guardian_relationship?->label() }})</p>
                    <p class="mt-1 text-sm"><a href="{{ Phone::telLink($registration->guardian_phone) }}" class="font-semibold text-woka underline underline-offset-2 dark:text-woka-light">{{ Phone::display($registration->guardian_phone) }}</a></p>
                    <p class="mt-2 text-sm text-hutan/70 dark:text-santan/70">{{ __('Pendaftar menyatakan orang tua atau wali menyetujui, :date.', ['date' => tanggal_jam($registration->guardian_consented_at)]) }}</p>
                </x-card>
            @endif

            @if ($registration->documents->isNotEmpty())
                <x-card :title="__('Dokumen')">
                    <ul class="divide-y divide-woka-100 dark:divide-hutan-800">
                        @foreach ($registration->documents as $document)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <div class="min-w-0"><p class="break-words font-semibold">{{ $document->label }}</p><p class="text-xs text-hutan/60 dark:text-santan/60">{{ $document->mime === 'application/pdf' ? 'PDF' : 'JPG' }}, {{ angka($document->size / 1024) }} KB</p></div>
                                <flux:button size="sm" icon="eye" :href="route('master.registrations.document', $document)" target="_blank">{{ __('Buka') }}</flux:button>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>

        <div class="space-y-4">
            <x-card :title="__('Hasil seleksi')">
                <x-status-badge :status="$registration->status" size="lg" />
                @if ($registration->reviewed_at)
                    <p class="mt-2 text-sm text-hutan/70 dark:text-santan/70">{{ __('Diputuskan :name, :date', ['name' => $registration->reviewer->name ?? '–', 'date' => tanggal_jam($registration->reviewed_at)]) }}</p>
                @endif

                @if ($canManage && ! $registration->isEnrolled())
                    <div class="mt-5"><flux:textarea wire:model="note" rows="2" maxlength="500" :label="__('Catatan panitia (opsional)')" :description="__('Tidak terlihat oleh pendaftar.')" /></div>
                    <div class="mt-4 flex flex-wrap gap-2">
                        @if ($registration->status !== RegistrationStatus::Accepted)
                            <flux:button variant="primary" icon="check" wire:click="accept">{{ __('Terima') }}</flux:button>
                        @endif
                        @if ($registration->status !== RegistrationStatus::Rejected)
                            <flux:button icon="x-mark" wire:click="reject">{{ __('Belum diterima') }}</flux:button>
                        @endif
                        @if ($registration->status !== RegistrationStatus::Submitted)
                            <flux:button variant="ghost" icon="arrow-uturn-left" wire:click="reopen">{{ __('Batalkan keputusan') }}</flux:button>
                        @endif
                    </div>
                @elseif ($registration->review_note)
                    <p class="mt-3 whitespace-pre-line break-words text-sm">{{ $registration->review_note }}</p>
                @endif
            </x-card>

            @if ($registration->isEnrolled())
                <x-card :title="__('Akun peserta')" data-test="account-card">
                    <p class="font-semibold">{{ $registration->user?->name }}</p>
                    <p class="text-sm text-hutan/70 dark:text-santan/70">{{ $registration->user?->classrooms->last()?->label() ?? __('Belum punya kelas') }}</p>
                    <flux:button class="mt-3" icon="user" :href="route('master.participants.show', $registration->user_id)" wire:navigate>{{ __('Buka data peserta') }}</flux:button>
                </x-card>
            @elseif ($canManage && $registration->status === RegistrationStatus::Accepted)
                <x-card :title="__('Buat akun peserta')" :subtitle="__('Akun diisi dari data pendaftaran. Peserta masuk dengan No. HP dan kata sandi awal peserta.')">
                    @if ($classrooms->isEmpty())
                        <flux:callout icon="building-library" color="amber" :heading="__('Belum ada Kelas Bahasa :language yang aktif', ['language' => __($registration->language->name)])" :text="__('Buat angkatan dan kelasnya dulu di menu Angkatan dan Kelas.')" />
                    @else
                        <form wire:submit="enroll" class="space-y-4">
                            <flux:select wire:model="classroom_id" :label="__('Kelas')">
                                <flux:select.option value="">{{ __('Pilih kelas') }}</flux:select.option>
                                @foreach ($classrooms as $classroom)
                                    <flux:select.option :value="$classroom->id">{{ $classroom->label() }} ({{ $classroom->batch->name }})</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:switch wire:model="lives_in_dorm" :label="__('Tinggal di asrama')" />
                            <flux:button type="submit" variant="primary" icon="user-plus" class="w-full">{{ __('Buat akun peserta') }}</flux:button>
                        </form>
                    @endif
                </x-card>
            @endif

            @if ($canDelete)
                <x-confirm-button action="delete" :label="__('Hapus data pendaftar')" variant="ghost" :title="__('Hapus data :name?', ['name' => $registration->name])"
                                  :message="__('Data dan dokumennya dihapus permanen dan tidak bisa dikembalikan.')" :confirmLabel="__('Ya, hapus')" />
            @endif
        </div>
    </div>
</div>
