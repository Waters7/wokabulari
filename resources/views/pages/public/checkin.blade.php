<?php

use App\Actions\Sessions\RecordPublicCheckin;
use App\Http\Requests\PublicCheckinRequest;
use App\Models\LearningSession;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Absen QR tanpa login: semua hadirin mengisi nama, instansi, jabatan, cara hadir (onsite/online), dan No. HP.
 * Peserta dan pengajar dikenali dari No. HP yang terdaftar; nomor lain tercatat sebagai tamu.
 */
new #[Layout('layouts::auth')] #[Title('Absen kehadiran')] class extends Component {
    #[Locked]
    public int $sessionId;

    public string $name = '';

    public string $institution = '';

    public string $position = '';

    public string $attendance_mode = '';

    public string $phone = '';

    /** @var array{name: string|null, type: string, time: string, created: bool}|null */
    public ?array $done = null;

    public function mount(string $token): void
    {
        $this->sessionId = LearningSession::query()->where('public_checkin_token', $token)->firstOrFail()->id;
    }

    protected function session(): LearningSession
    {
        return LearningSession::query()->with('classroom')->findOrFail($this->sessionId);
    }

    public function submit(RecordPublicCheckin $checkin): void
    {
        $this->resetErrorBag();
        $data = $this->validate(PublicCheckinRequest::fieldRules(), [], PublicCheckinRequest::attributeNames());

        try {
            $result = $checkin->handle($this->session(), $data, request()->ip(), request()->userAgent());
        } catch (\InvalidArgumentException $e) {
            $this->addError('phone', $e->getMessage());

            return;
        }

        $record = $result['checkin'];

        // Nomor yang sudah tercatat: nama pencatat sebelumnya tidak ditampilkan agar tidak bocor ke orang lain.
        $this->done = [
            'name' => $result['created'] ? $record->name : null,
            'type' => $record->attendee_type->label(),
            'time' => $record->created_at->format('H.i'),
            'created' => $result['created'],
        ];
    }

    /** Absen berikutnya dari HP yang sama (mis. tamu yang tidak membawa HP). */
    public function again(): void
    {
        $this->reset('name', 'institution', 'position', 'attendance_mode', 'phone', 'done');
        $this->resetErrorBag();
    }

    public function with(): array
    {
        $session = $this->session();

        return [
            'session' => $session,
            'open' => $session->publicCheckinIsOpen(),
            'notYet' => ($session->public_checkin_opens_at?->isFuture() ?? false) && ($session->public_checkin_closes_at?->isFuture() ?? false),
        ];
    }
}; ?>

<div>
    <p class="text-xs font-bold uppercase tracking-wide text-woka">{{ setting('program.name') }}</p>
    <h1 class="mt-1 font-display text-2xl font-bold">{{ __('Absen kehadiran') }}</h1>
    <p class="mt-1 text-sm font-semibold">{{ $session->topic }}</p>
    <p class="text-sm text-hutan/60 dark:text-santan/60">{{ tanggal_panjang($session->date) }} · {{ $session->timeRange() }} WITA</p>

    <div class="mt-6">
        @if ($done)
            <div class="rounded-2xl bg-woka-50 p-5 text-center ring-1 ring-woka-100 dark:bg-hutan-800 dark:ring-hutan-800" role="status" data-test="checkin-done">
                <flux:icon.check-circle variant="solid" class="mx-auto size-14 text-woka" />
                <p class="mt-2 font-display text-xl font-bold">{{ $done['created'] ? __('Kehadiran tercatat') : __('Sudah tercatat hadir') }}</p>
                <p class="mt-1">{{ $done['created'] ? __('Terima kasih, :name.', ['name' => $done['name']]) : __('Nomor ini sudah absen sebelumnya.') }}</p>
                <p class="mt-1 text-sm text-hutan/70 dark:text-santan/70">{{ __(':type · pukul :time WITA', ['type' => $done['type'], 'time' => $done['time']]) }}</p>
            </div>
            <flux:button wire:click="again" icon="user-plus" class="mt-4 w-full">{{ __('Absen untuk orang lain') }}</flux:button>
        @elseif (! $open)
            <flux:callout icon="clock" :color="$notYet ? 'amber' : 'zinc'"
                          :heading="$notYet ? __('Absen belum dibuka') : __('Absen sudah ditutup')"
                          :text="__('Absen dibuka :opens sampai :closes WITA.', ['opens' => tanggal_jam($session->public_checkin_opens_at), 'closes' => tanggal_jam($session->public_checkin_closes_at)])" />
        @else
            <form wire:submit="submit" method="post" onsubmit="return false" class="space-y-4">
                <flux:input wire:model="name" :label="__('Nama lengkap')" autocomplete="name" />
                <flux:input wire:model="institution" :label="__('Instansi')" :placeholder="__('mis. Dinas Kesehatan')" autocomplete="organization" />
                <flux:input wire:model="position" :label="__('Jabatan')" :placeholder="__('mis. Kepala Seksi, Peserta')" autocomplete="organization-title" />
                <flux:radio.group wire:model="attendance_mode" :label="__('Cara hadir')" variant="segmented">
                    @foreach (\App\Enums\CheckinMode::cases() as $mode)
                        <flux:radio :value="$mode->value" :label="$mode->label()" />
                    @endforeach
                </flux:radio.group>
                <flux:input wire:model="phone" :label="__('No. HP')" type="tel" inputmode="tel" autocomplete="tel" placeholder="08xxxxxxxxxx"
                            :description="__('Peserta dan pengajar: pakai No. HP yang terdaftar di Wokabulari.')" />
                <flux:button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled">{{ __('Kirim') }}</flux:button>
            </form>
        @endif
    </div>
</div>
