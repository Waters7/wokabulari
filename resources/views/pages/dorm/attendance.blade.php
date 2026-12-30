<?php

use App\Actions\Dorm\RecordDormAttendance;
use App\Enums\DormAttendanceStatus;
use App\Enums\PointEvent;
use App\Http\Requests\DailyAttendanceRequest;
use App\Models\DormAttendance;
use App\Services\Gamification\PointService;
use Flux\Flux;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Absen asrama')] class extends Component {
    public ?string $error = null;

    public int $attempt = 0;

    #[Computed]
    public function tonight(): ?DormAttendance
    {
        return DormAttendance::query()->where('user_id', auth()->id())->whereDate('date', today())->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function submit(array $payload, RecordDormAttendance $record): void
    {
        $this->authorize('create', DormAttendance::class);
        $this->error = null;
        $this->attempt++;

        $validator = Validator::make($payload, DailyAttendanceRequest::rulesFor());
        if ($validator->fails()) {
            $this->error = __('Data absen tidak lengkap. Ulangi pengambilan wajah.');

            return;
        }

        try {
            $attendance = $record->handle(auth()->user(), $validator->validated());
        } catch (\InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }

        unset($this->tonight);

        $penalty = app(PointService::class)->penaltyLabel(PointEvent::DormAttendanceLate);
        match (true) {
            $attendance->status === DormAttendanceStatus::Rejected => Flux::toast(variant: 'danger', text: __('Absen ditolak: :reject_reason', ['reject_reason' => $attendance->reject_reason])),
            $attendance->is_late => Flux::toast(variant: 'warning', text: __('Absen asrama tercatat TERLAMBAT:value.', ['value' => ($penalty ? ' ('.$penalty.')' : '')])),
            default => Flux::toast(variant: 'success', text: __('Absen asrama tercatat. Selamat istirahat!')),
        };
    }

    public function with(): array
    {
        $user = auth()->user();
        $dormitory = $user->currentDormitory();

        return [
            'dormitory' => $dormitory,
            'room' => $user->currentRoomAssignment?->room,
            'window' => $dormitory?->checkWindow(),
            'lateUntil' => $dormitory?->lateUntil(),
            'penalty' => app(PointService::class)->penaltyLabel(PointEvent::DormAttendanceLate),
            'curfew' => $dormitory?->curfewAt(),
            'needsFace' => config('wokabulari.face_verification_enabled') && ! $user->profile?->hasFaceReference(),
            'history' => DormAttendance::query()->where('user_id', $user->id)->whereDate('date', '<', today())->latest('date')->limit(14)->get(),
        ];
    }
}; ?>

<div class="mx-auto max-w-md">
    <x-page-header :title="__('Absen asrama')" :subtitle="tanggal_panjang(now())" />

    @php($tonight = $this->tonight)

    @if (! auth()->user()->livesInDorm())
        <x-empty-state icon="home-modern" :title="__('Kamu terdaftar tidak tinggal di asrama')" :description="__('Absen malam tidak berlaku. Bila sebenarnya tinggal di asrama, hubungi tim kerja.')" />
    @elseif (! $dormitory)
        <x-empty-state icon="home-modern" :title="__('Belum ada kamar asrama')" :description="__('Hubungi pengelola asrama agar kamu ditempatkan di kamar.')" />
    @elseif ($tonight && $tonight->status !== DormAttendanceStatus::Rejected)
        <x-card class="text-center">
            <div class="mx-auto mb-3 flex size-16 items-center justify-center rounded-full bg-woka-50 text-woka dark:bg-hutan-800">
                <flux:icon :name="$tonight->status === DormAttendanceStatus::SickInRoom ? 'heart' : 'moon'" class="size-10" />
            </div>
            <p class="font-display text-xl font-bold">{{ __('Status malam ini') }}</p>
            <div class="mt-2"><x-status-badge :status="$tonight->status" size="lg" /></div>
            @if ($tonight->checked_in_at && $tonight->attempts > 0)
                <p class="mt-2 text-sm text-hutan/70 dark:text-santan/70">{{ __('Absen pukul :time WITA', ['time' => jam($tonight->checked_in_at)]) }}</p>
            @endif
            @if ($tonight->is_late)
                <p class="mt-2 text-sm font-semibold text-rica" data-test="late-notice">{{ __('Tercatat terlambat (lewat :time WITA):value.', ['time' => jam($window[1]), 'value' => $penalty ? __(' · :penalty setelah dikonfirmasi', ['penalty' => $penalty]) : '']) }}</p>
            @endif
            @if ($tonight->status === DormAttendanceStatus::PendingConfirmation)
                <p class="mt-2 text-sm text-hutan/70 dark:text-santan/70">{{ __('Pengelola asrama akan mengonfirmasi kehadiranmu.') }}</p>
            @endif
            @if ($tonight->note)
                <p class="mt-2 text-xs text-hutan/60 dark:text-santan/60">{{ $tonight->note }}</p>
            @endif
        </x-card>
    @elseif ($needsFace)
        <flux:callout icon="face-smile" color="amber" :heading="__('Daftarkan wajah dulu')" :text="__('Absen asrama memakai verifikasi wajah yang sama dengan absen harian.')" />
        <flux:button class="mt-3 w-full" variant="primary" icon="face-smile" :href="route('face.enroll')" wire:navigate>{{ __('Daftarkan wajah') }}</flux:button>
    @else
        <x-card class="mb-4">
            <div class="flex items-center gap-3 text-sm">
                <flux:icon.home-modern class="size-6 shrink-0 text-woka" />
                <div>
                    <p class="font-semibold">{{ $dormitory->name }}@if ($room) {{ __('· Kamar :number', ['number' => $room->number]) }}@endif</p>
                    <p class="text-hutan/60 dark:text-santan/60">{{ __('Absen :time–:time_b WITA (terlambat s.d. :time_c) · jam malam :time_d', ['time' => jam($window[0]), 'time_b' => jam($window[1]), 'time_c' => jam($lateUntil), 'time_d' => jam($curfew)]) }}</p>
                </div>
            </div>
        </x-card>

        @if ($tonight?->status === DormAttendanceStatus::Rejected)
            <flux:callout icon="x-circle" color="red" class="mb-4" :heading="__('Absen sebelumnya ditolak')" :text="__(':reject_reason Silakan coba lagi.', ['reject_reason' => $tonight->reject_reason])" />
        @endif

        @if ($error)
            <flux:callout icon="exclamation-triangle" color="red" class="mb-4" :text="$error" />
        @endif

        @if (now()->between($window[0], $lateUntil))
            @if (now()->gt($window[1]))
                <flux:callout icon="clock" color="amber" class="mb-4" data-test="late-warning" :heading="__('Sudah lewat jam absen asrama')"
                              :text="__('Jendela absen sampai :time WITA. Absen masih bisa s.d. :time_2, tetapi tercatat TERLAMBAT:value.', ['time' => jam($window[1]), 'time_2' => jam($lateUntil), 'value' => ($penalty ? ' '.__('dan poin berkurang (:points)', ['points' => $penalty]) : '')])" />
            @endif
            <x-face-camera mode="verify" action="submit" :needs-location="true" :start-label="__('Mulai absen asrama')" wire:key="dorm-{{ $attempt }}" />
            <p class="mt-4 text-center text-xs text-hutan/60 dark:text-santan/60">{{ __('Pastikan kamu berada di area asrama dan GPS aktif.') }}</p>
        @else
            <x-empty-state icon="clock" :title="now()->lt($window[0]) ? __('Absen belum dibuka') : __('Jendela absen sudah ditutup')"
                           :description="now()->lt($window[0]) ? __('Absen asrama dibuka pukul :time WITA.', ['time' => jam($window[0])]) : __('Belum absen? Lapor ke pengelola asrama untuk apel manual.')" />
        @endif
    @endif

    @if ($history->isNotEmpty())
        <h2 class="mb-2 mt-6 text-sm font-bold uppercase tracking-wide text-hutan/60 dark:text-santan/60">{{ __('14 malam terakhir') }}</h2>
        <x-card :padding="false" class="divide-y divide-woka-100 dark:divide-hutan-800">
            @foreach ($history as $item)
                <div class="flex items-center justify-between px-4 py-2.5 text-sm" wire:key="dh-{{ $item->id }}">
                    <span>{{ tanggal($item->date, 'D, j M') }}</span>
                    <span class="flex items-center gap-1">
                        @if ($item->is_late)<flux:badge size="sm" color="amber">{{ __('Terlambat') }}</flux:badge>@endif
                        <x-status-badge :status="$item->status" />
                    </span>
                </div>
            @endforeach
        </x-card>
    @endif
</div>
