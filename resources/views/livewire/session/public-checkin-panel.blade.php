<?php

use App\Actions\Sessions\ManagePublicCheckin;
use App\Enums\CheckinAttendeeType;
use App\Enums\CheckinMode;
use App\Http\Requests\PublicCheckinSettingsRequest;
use App\Models\LearningSession;
use App\Models\SessionCheckin;
use App\Services\QrCodeService;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Livewire\Component;

/**
 * Absen QR tanpa login untuk acara (mis. penutupan): QR, jam buka, dan daftar hadir peserta, pengajar, dan tamu.
 */
new class extends Component {
    public LearningSession $session;

    public bool $showSettings = false;

    public string $opens_at = '';

    public string $closes_at = '';

    public function openSettings(ManagePublicCheckin $manage): void
    {
        $this->authorize('manage', [SessionCheckin::class, $this->session]);
        [$opens, $closes] = $this->session->public_checkin_token
            ? [$this->session->public_checkin_opens_at, $this->session->public_checkin_closes_at]
            : $manage->defaultWindow($this->session);
        $this->opens_at = $opens->format('Y-m-d\TH:i');
        $this->closes_at = $closes->format('Y-m-d\TH:i');
        $this->resetErrorBag();
        $this->showSettings = true;
    }

    public function save(ManagePublicCheckin $manage): void
    {
        $this->authorize('manage', [SessionCheckin::class, $this->session]);
        $this->validate(PublicCheckinSettingsRequest::fieldRules(), [], ['opens_at' => __('jam buka'), 'closes_at' => __('jam tutup')]);
        $manage->open($this->session, Carbon::parse($this->opens_at), Carbon::parse($this->closes_at));
        $this->showSettings = false;
        Flux::toast(variant: 'success', text: __('Absen QR disimpan.'));
    }

    public function close(ManagePublicCheckin $manage): void
    {
        $this->authorize('manage', [SessionCheckin::class, $this->session]);
        $manage->close($this->session);
        Flux::toast(text: __('Absen QR ditutup.'));
    }

    public function with(): array
    {
        $this->authorize('viewAny', [SessionCheckin::class, $this->session]);
        $token = $this->session->public_checkin_token;
        $checkins = $token ? $this->session->checkins()->latest()->get() : collect();
        $url = $token ? route('checkin.public', $token) : null;

        return [
            'url' => $url,
            'qr' => $url ? app(QrCodeService::class)->svg($url, 200) : null,
            'open' => $this->session->publicCheckinIsOpen(),
            'checkins' => $checkins,
            'counts' => collect(CheckinAttendeeType::cases())->mapWithKeys(fn ($type) => [$type->value => $checkins->where('attendee_type', $type)->count()])->filter(),
            'modes' => collect(CheckinMode::cases())->mapWithKeys(fn ($mode) => [$mode->value => $checkins->where('attendance_mode', $mode)->count()])->filter(),
            'canManage' => auth()->user()->can('manage', [SessionCheckin::class, $this->session]),
        ];
    }
}; ?>

<div @if ($open) wire:poll.15s @endif>
    @if (! $url)
        @if ($canManage)
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white px-4 py-3 text-sm ring-1 ring-woka-100 dark:bg-hutan-900 dark:ring-hutan-800" data-test="public-checkin-panel">
                <p class="min-w-0 text-hutan/70 dark:text-santan/70">{{ __('Acara dengan tamu, seperti penutupan? Buka absen QR tanpa login.') }}</p>
                <flux:button size="sm" icon="qr-code" wire:click="openSettings">{{ __('Buka absen QR') }}</flux:button>
            </div>
        @endif
    @else
        <x-card class="mb-4" data-test="public-checkin-panel">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="font-display text-lg font-bold">{{ __('Absen QR tanpa login') }}</p>
                    <p class="text-sm text-hutan/60 dark:text-santan/60">{{ __('Semua hadirin mengisi nama, instansi, jabatan, cara hadir (onsite/online), dan No. HP. Peserta dan pengajar dikenali dari No. HP; peserta kelas ini otomatis tercatat hadir di sesi.') }}</p>
                </div>
                <flux:badge :color="$open ? 'green' : 'zinc'">{{ $open ? __('Dibuka') : __('Ditutup') }}</flux:badge>
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-[auto_minmax(0,1fr)] sm:items-start">
                <div class="mx-auto w-48 rounded-xl bg-white p-2 ring-1 ring-woka-100 [&>svg]:h-auto [&>svg]:w-full" role="img" aria-label="{{ __('QR absen') }}">{!! $qr !!}</div>
                <div class="min-w-0 space-y-2 text-sm">
                    <p>{{ __('Dibuka :opens sampai :closes WITA.', ['opens' => tanggal_jam($session->public_checkin_opens_at), 'closes' => tanggal_jam($session->public_checkin_closes_at)]) }}</p>
                    <p class="break-all rounded-lg bg-santan px-2 py-1.5 font-mono text-xs dark:bg-hutan-950">{{ $url }}</p>
                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" icon="printer" :href="route('teach.sessions.checkin-poster', $session)" target="_blank">{{ __('Cetak QR') }}</flux:button>
                        <flux:button size="sm" icon="document-arrow-down" :href="route('teach.sessions.checkins-excel', $session)">{{ __('Unduh Excel') }}</flux:button>
                        @if ($canManage)
                            <flux:button size="sm" icon="clock" wire:click="openSettings">{{ $open ? __('Ubah jam') : __('Buka lagi') }}</flux:button>
                            @if ($open)
                                <x-confirm-button action="close" :label="__('Tutup sekarang')" icon="lock-closed" variant="danger"
                                                  :title="__('Tutup absen QR?')" :message="__('QR tidak bisa dipakai lagi sampai dibuka kembali.')" :confirmLabel="__('Ya, tutup')" />
                            @endif
                        @endif
                    </div>
                </div>
            </div>
        </x-card>

        <x-card class="mb-4" :padding="false">
            <div class="flex flex-wrap items-center gap-2 px-4 pt-4 sm:px-5">
                <p class="font-semibold">{{ jumlah(':count hadir', $checkins->count(), ['count' => $checkins->count()]) }}</p>
                @foreach ($counts as $type => $count)
                    <flux:badge size="sm" :color="CheckinAttendeeType::from($type)->color()">{{ CheckinAttendeeType::from($type)->label() }}: {{ $count }}</flux:badge>
                @endforeach
                @foreach ($modes as $mode => $count)
                    <flux:badge size="sm" :color="CheckinMode::from($mode)->color()">{{ CheckinMode::from($mode)->label() }}: {{ $count }}</flux:badge>
                @endforeach
            </div>
            @if ($checkins->isEmpty())
                <p class="px-4 pb-4 pt-2 text-sm text-hutan/60 sm:px-5 dark:text-santan/60">{{ __('Belum ada yang absen lewat QR.') }}</p>
            @else
                <ul class="mt-2 divide-y divide-woka-100 dark:divide-hutan-800">
                    @foreach ($checkins as $checkin)
                        <li class="flex items-start gap-3 px-4 py-2.5 sm:px-5" wire:key="ck-{{ $checkin->id }}">
                            <span class="w-11 shrink-0 pt-0.5 text-xs tabular-nums text-hutan/60 dark:text-santan/60">{{ $checkin->created_at->format('H.i') }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="break-words font-semibold">{{ $checkin->name }}</p>
                                <p class="break-words text-xs text-hutan/60 dark:text-santan/60">{{ collect([$checkin->position, $checkin->institution, \App\Support\Phone::display($checkin->phone)])->filter()->implode(' · ') }}</p>
                            </div>
                            <div class="flex shrink-0 flex-col items-end gap-1">
                                <flux:badge size="sm" :color="$checkin->attendee_type->color()">{{ $checkin->attendee_type->label() }}</flux:badge>
                                <flux:badge size="sm" :color="$checkin->attendance_mode->color()">{{ $checkin->attendance_mode->label() }}</flux:badge>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    @endif

    <flux:modal wire:model.self="showSettings" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ __('Jam absen QR') }}</flux:heading>
            <flux:input wire:model="opens_at" type="datetime-local" :label="__('Dibuka')" />
            <flux:input wire:model="closes_at" type="datetime-local" :label="__('Ditutup')" />
            <flux:text class="text-xs">{{ __('Waktu dalam WITA. Di luar jam ini, QR menampilkan pesan bahwa absen belum dibuka atau sudah ditutup.') }}</flux:text>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
