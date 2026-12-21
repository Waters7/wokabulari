<?php

use App\Actions\Sessions\RecordPublicCheckin;
use App\Http\Requests\PublicCheckinRequest;
use App\Models\LearningSession;
use App\Models\SessionCheckin;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Absen QR tanpa login: isi No. HP; nomor terdaftar langsung tercatat, nomor lain mengisi nama & instansi (tamu).
 */
new #[Layout('layouts::auth')] #[Title('Absen kehadiran')] class extends Component {
    #[Locked]
    public int $sessionId;

    public string $phone = '';

    public string $name = '';

    public string $institution = '';

    public bool $needsGuestDetails = false;

    /** @var array{name: string, type: string, time: string, created: bool}|null */
    public ?array $done = null;

    public function mount(string $token): void
    {
        $this->sessionId = LearningSession::query()->where('public_checkin_token', $token)->firstOrFail()->id;
    }

    protected function session(): LearningSession
    {
        return LearningSession::query()->with('classroom')->findOrFail($this->sessionId);
    }

    public function check(RecordPublicCheckin $checkin): void
    {
        $this->resetErrorBag();
        $this->validate(PublicCheckinRequest::phoneRules(), [], PublicCheckinRequest::attributeNames());

        try {
            $found = $checkin->lookup($this->session(), $this->phone, request()->ip());
        } catch (\InvalidArgumentException $e) {
            $this->addError('phone', $e->getMessage());

            return;
        }

        if ($found['existing']) {
            $this->finish($found['existing'], false);
        } elseif (! $found['user']) {
            $this->needsGuestDetails = true;
        } else {
            $this->submit($checkin);
        }
    }

    public function submit(RecordPublicCheckin $checkin): void
    {
        $this->resetErrorBag();
        $rules = PublicCheckinRequest::phoneRules() + ($this->needsGuestDetails ? PublicCheckinRequest::guestRules() : []);
        $this->validate($rules, [], PublicCheckinRequest::attributeNames());

        try {
            $result = $checkin->handle($this->session(), ['phone' => $this->phone, 'name' => $this->name, 'institution' => $this->institution], request()->ip(), request()->userAgent());
        } catch (\InvalidArgumentException $e) {
            $this->addError($this->needsGuestDetails ? 'name' : 'phone', $e->getMessage());

            return;
        }

        $this->finish($result['checkin'], $result['created']);
    }

    protected function finish(SessionCheckin $checkin, bool $created): void
    {
        // Untuk akun terdaftar cukup nama depan: halaman ini terbuka untuk siapa saja.
        $name = $checkin->user_id ? strtok($checkin->name, ' ') : $checkin->name;

        $this->done = ['name' => (string) $name, 'type' => $checkin->attendee_type->label(), 'time' => $checkin->created_at->format('H.i'), 'created' => $created];
    }

    /** Absen berikutnya dari HP yang sama (mis. tamu yang tidak membawa HP). */
    public function again(): void
    {
        $this->reset('phone', 'name', 'institution', 'needsGuestDetails', 'done');
        $this->resetErrorBag();
    }

    public function changePhone(): void
    {
        $this->reset('name', 'institution', 'needsGuestDetails');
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
                <p class="mt-1">{{ __('Terima kasih, :name.', ['name' => $done['name']]) }}</p>
                <p class="mt-1 text-sm text-hutan/70 dark:text-santan/70">{{ __(':type · pukul :time WITA', ['type' => $done['type'], 'time' => $done['time']]) }}</p>
            </div>
            <flux:button wire:click="again" icon="user-plus" class="mt-4 w-full">{{ __('Absen untuk orang lain') }}</flux:button>
        @elseif (! $open)
            <flux:callout icon="clock" :color="$notYet ? 'amber' : 'zinc'"
                          :heading="$notYet ? __('Absen belum dibuka') : __('Absen sudah ditutup')"
                          :text="__('Absen dibuka :opens sampai :closes WITA.', ['opens' => tanggal_jam($session->public_checkin_opens_at), 'closes' => tanggal_jam($session->public_checkin_closes_at)])" />
        @else
            <form wire:submit="{{ $needsGuestDetails ? 'submit' : 'check' }}" class="space-y-4">
                <flux:input wire:model="phone" :label="__('No. HP')" type="tel" inputmode="tel" autocomplete="tel" placeholder="08xxxxxxxxxx"
                            :readonly="$needsGuestDetails" :description="$needsGuestDetails ? null : __('Peserta dan pengajar: pakai No. HP yang terdaftar di Wokabulari.')" />

                @if ($needsGuestDetails)
                    <flux:callout icon="information-circle" color="sky" :text="__('Nomor ini belum terdaftar. Isi nama dan instansi untuk absen sebagai tamu.')" />
                    <flux:input wire:model="name" :label="__('Nama lengkap')" autocomplete="name" />
                    <flux:input wire:model="institution" :label="__('Instansi / asal')" :placeholder="__('mis. Dinas Kesehatan')" />
                @endif

                <flux:button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled">{{ $needsGuestDetails ? __('Kirim') : __('Absen') }}</flux:button>

                @if ($needsGuestDetails)
                    <flux:button wire:click="changePhone" variant="ghost" class="w-full">{{ __('Ganti nomor') }}</flux:button>
                @endif
            </form>
        @endif
    </div>
</div>
