<?php

use App\Actions\Attendance\RecordDailyAttendance;
use App\Actions\Attendance\SubmitLateAttendance;
use App\Enums\AttendanceStatus;
use App\Enums\PointEvent;
use App\Http\Requests\DailyAttendanceRequest;
use App\Models\DailyAttendance;
use App\Models\LateAttendanceRequest;
use App\Services\Gamification\PointService;
use App\Support\AttendanceSchedule;
use Flux\Flux;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Absen harian')] class extends Component {
    public ?string $error = null;

    public int $attempt = 0;

    /** Formulir absen terlambat: tanggal terpilih (Y-m-d), alasan, dan galat terakhir. */
    public string $lateDate = '';

    public string $lateReason = '';

    public ?string $lateError = null;

    public int $lateAttempt = 0;

    #[Computed]
    public function today(): ?DailyAttendance
    {
        return DailyAttendance::query()->where('user_id', auth()->id())->whereDate('date', today())->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function submit(array $payload, RecordDailyAttendance $record): void
    {
        $this->authorize('create', DailyAttendance::class);
        $this->error = null;

        $validator = Validator::make($payload, DailyAttendanceRequest::rulesFor());
        if ($validator->fails()) {
            $this->error = __('Data absen tidak lengkap. Ulangi pengambilan wajah.');
            $this->attempt++;

            return;
        }

        try {
            $attendance = $record->handle(auth()->user(), $validator->validated());
        } catch (\InvalidArgumentException $e) {
            $this->error = $e->getMessage();
            $this->attempt++;

            return;
        }

        unset($this->today);
        $this->attempt++;

        if ($attendance->isAttended()) {
            $penalty = app(PointService::class)->penaltyLabel(PointEvent::DailyAttendanceLate);
            Flux::toast(variant: $attendance->status === AttendanceStatus::Late ? 'warning' : 'success', text: $attendance->status === AttendanceStatus::Late
                ? __('Absen tercatat TERLAMBAT:value. Besok usahakan lebih pagi!', ['value' => ($penalty ? ' ('.$penalty.')' : '')])
                : __('Absen tercatat. Selamat belajar!'));
        } else {
            Flux::toast(variant: 'danger', text: __('Absen ditolak: :reject_reason', ['reject_reason' => $attendance->reject_reason]));
        }
    }

    /** Buka formulir absen terlambat untuk satu tanggal yang masih bisa diajukan. */
    public function chooseLate(string $date, SubmitLateAttendance $late): void
    {
        $this->authorize('create', LateAttendanceRequest::class);
        $allowed = collect($late->eligibleDates(auth()->user()))->map->toDateString();
        $this->lateDate = $allowed->contains($date) ? $date : '';
        $this->lateError = null;
    }

    public function cancelLate(): void
    {
        $this->reset('lateDate', 'lateReason', 'lateError');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function submitLate(array $payload, SubmitLateAttendance $late): void
    {
        $this->authorize('create', LateAttendanceRequest::class);
        $this->lateError = null;

        $validator = Validator::make($payload, DailyAttendanceRequest::rulesFor());
        if ($validator->fails()) {
            $this->lateError = __('Data swafoto tidak lengkap. Ulangi pengambilan wajah.');
            $this->lateAttempt++;

            return;
        }

        try {
            $late->handle(auth()->user(), $this->lateDate, $this->lateReason, $validator->validated());
        } catch (\InvalidArgumentException $e) {
            $this->lateError = $e->getMessage();
            $this->lateAttempt++;

            return;
        }

        $this->reset('lateDate', 'lateReason');
        $this->lateAttempt++;
        Flux::toast(variant: 'success', text: __('Pengajuan absen terlambat terkirim. Tunggu persetujuan pengajar.'));
    }

    public function with(SubmitLateAttendance $late): array
    {
        $user = auth()->user();
        $classroom = $user->activeClassroom();
        $schedule = AttendanceSchedule::forBatch($classroom?->batch);
        $now = now();

        return [
            'lateDates' => $late->eligibleDates($user),
            'lateRequests' => LateAttendanceRequest::query()->where('user_id', $user->id)->with('reviewer:id,name')->latest('date')->limit(5)->get(),
            'classroom' => $classroom,
            'needsFace' => config('wokabulari.face_verification_enabled') && ! $user->profile?->hasFaceReference(),
            'schedule' => $schedule,
            'late' => $now->gt($schedule->lateAfterOn($now)),
            'penalty' => app(PointService::class)->penaltyLabel(PointEvent::DailyAttendanceLate),
            // Status jadwal hari ini: off (bukan hari absen), early (belum dibuka), closed (sudah ditutup), open.
            'window' => match (true) {
                ! $schedule->isScheduledDay($now) => 'off',
                $now->lt($schedule->opensOn($now)) => 'early',
                ($closes = $schedule->closesOn($now)) && $now->gt($closes) => 'closed',
                default => 'open',
            },
        ];
    }
}; ?>

<div class="mx-auto max-w-md">
    <x-page-header :title="__('Absen harian')" :subtitle="tanggal_panjang(now())" />

    @php($today = $this->today)

    @if ($lateDate)
        {{-- Formulir absen terlambat menggantikan tampilan absen biasa agar hanya satu kamera aktif. --}}
    @elseif ($today && $today->isAttended())
        <x-card class="text-center">
            <div class="mx-auto mb-3 flex size-16 animate-pop-in items-center justify-center rounded-full bg-woka-50 text-woka dark:bg-hutan-800">
                <flux:icon.check-badge class="size-10" />
            </div>
            <p class="font-display text-xl font-bold">{{ __('Kamu sudah absen hari ini!') }}</p>
            <p class="mt-1 text-sm text-hutan/70 dark:text-santan/70">{{ __('Tercatat pukul :time WITA', ['time' => jam($today->checked_in_at)]) }}</p>
            <div class="mt-3"><x-status-badge :status="$today->status" size="lg" /></div>
            @if ($today->status === AttendanceStatus::Late)
                <p class="mt-2 text-sm font-semibold text-rica" data-test="late-notice">{{ __('Tercatat terlambat (lewat :time WITA):value.', ['time' => jam($schedule->lateAfter), 'value' => $penalty ? ' · '.$penalty : '']) }}</p>
            @endif
            @if ($today->approval_note)
                <p class="mt-3 text-xs text-hutan/60 dark:text-santan/60">{{ __('Ditandai manual: :approval_note', ['approval_note' => $today->approval_note]) }}</p>
            @endif
            <div class="mt-5 grid gap-2">
                @if (Route::has('sessions.code'))
                    <flux:button variant="primary" icon="qr-code" :href="route('sessions.code')" wire:navigate>{{ __('Input kode sesi') }}</flux:button>
                @endif
                <flux:button icon="calendar-days" :href="route('attendance.history')" wire:navigate>{{ __('Riwayat absen') }}</flux:button>
            </div>
        </x-card>
    @elseif ($today && in_array($today->status, [AttendanceStatus::Excused, AttendanceStatus::Sick, AttendanceStatus::Absent], true))
        <x-card class="text-center">
            <p class="font-display text-xl font-bold">{{ __('Status hari ini') }}</p>
            <div class="mt-3"><x-status-badge :status="$today->status" size="lg" /></div>
            <p class="mt-2 text-sm text-hutan/70 dark:text-santan/70">{{ $today->approval_note }}</p>
        </x-card>
    @elseif (! $classroom)
        <x-empty-state icon="building-library" :title="__('Belum terdaftar di kelas')" :description="__('Hubungi admin program agar kamu dimasukkan ke kelas.')" />
    @elseif ($window === 'off')
        <x-empty-state icon="calendar-days" :title="__('Hari ini tidak ada absen harian')"
                       :description="__('Jadwal absen angkatanmu: :days_label. Absen berikutnya :date, :opens_at WITA.', ['days_label' => $schedule->daysLabel(), 'date' => tanggal($schedule->nextScheduledDay(now()), 'l, j M'), 'opens_at' => jam($schedule->opensAt)])" />
    @elseif ($window === 'early')
        <x-empty-state icon="clock" :title="__('Absen belum dibuka')"
                       :description="__('Absen harian dibuka pukul :opens_at WITA (:hours_label).', ['opens_at' => jam($schedule->opensAt), 'hours_label' => $schedule->hoursLabel()])" />
    @elseif ($window === 'closed')
        <flux:callout icon="lock-closed" color="amber" :heading="__('Absen hari ini sudah ditutup')" data-test="closed-notice"
                      :text="__('Ditutup pukul :closes_at WITA. Terlambat datang? Ajukan absen terlambat di bawah beserta alasannya; pengajar akan meninjau.', ['closes_at' => jam($schedule->closesAt)])" />
    @elseif ($needsFace)
        <flux:callout icon="face-smile" color="amber" :heading="__('Daftarkan wajah dulu')" :text="__('Sebelum absen pertama, daftarkan wajah referensi (sekali saja).')" />
        <flux:button class="mt-3 w-full" variant="primary" icon="face-smile" :href="route('face.enroll')" wire:navigate>{{ __('Daftarkan wajah') }}</flux:button>
    @else
        <x-card class="mb-4">
            <div class="flex items-center gap-3 text-sm">
                <flux:icon.map-pin class="size-6 shrink-0 text-woka" />
                <div>
                    <p class="font-semibold">{{ $classroom->label() }}</p>
                    <p class="text-hutan/60 dark:text-santan/60">{{ __(':value · tepat waktu s.d. :time:value_b WITA', ['value' => $classroom->location?->name ?? __('Lokasi kelas'), 'time' => jam($schedule->lateAfter), 'value_b' => $schedule->closesAt ? __(', ditutup :time', ['time' => jam($schedule->closesAt)]) : '']) }}</p>
                </div>
            </div>
        </x-card>

        @if ($late)
            <flux:callout icon="clock" color="amber" class="mb-4" data-test="late-warning" :heading="__('Sudah lewat batas tepat waktu')"
                          :text="__('Batas tepat waktu pukul :late_after WITA. Absen tetap bisa, tetapi tercatat TERLAMBAT:value.', ['late_after' => jam($schedule->lateAfter), 'value' => ($penalty ? ' '.__('dan poin berkurang (:points)', ['points' => $penalty]) : '')])" />
        @endif

        @if ($today?->status === AttendanceStatus::Rejected)
            <flux:callout icon="x-circle" color="red" class="mb-4" :heading="__('Absen sebelumnya ditolak')" :text="__(':reject_reason Silakan coba lagi.', ['reject_reason' => $today->reject_reason])" />
        @endif

        @if ($error)
            <flux:callout icon="exclamation-triangle" color="red" class="mb-4" :text="$error" />
        @endif

        <x-face-camera mode="verify" action="submit" :needs-location="true" :start-label="__('Mulai absen')" wire:key="absen-{{ $attempt }}" />

        <p class="mt-4 text-center text-xs text-hutan/60 dark:text-santan/60">
            {{ __('Pastikan GPS aktif dan kamu berada di area kelas. Selfie disimpan privat dan hanya dilihat petugas.') }}
        </p>
    @endif

    {{-- Absen terlambat: setelah absen ditutup atau lupa absen (s.d. 2 hari), dengan swafoto + lokasi + alasan. --}}
    @if ($classroom && ($lateDate || $lateDates || $lateRequests->isNotEmpty()))
        <x-card class="mt-4" data-test="late-request">
            <div class="mb-2 flex items-center gap-2">
                <flux:icon.clock class="size-5 text-kunyit" />
                <p class="font-display text-lg font-bold">{{ __('Absen terlambat') }}</p>
            </div>

            @if ($lateDate)
                <p class="text-sm">{{ __('Pengajuan untuk') }} <strong>{{ tanggal($lateDate, 'l, j F Y') }}</strong>{{ __('. Tulis alasan, lalu ambil swafoto di lokasimu sekarang. Pengajar kelas atau admin program akan meninjau; bila disetujui, absen tercatat') }} <strong>{{ __('Terlambat') }}</strong>.</p>
                @if ($needsFace)
                    <flux:callout icon="face-smile" color="amber" class="mt-3" :heading="__('Daftarkan wajah dulu')" :text="__('Pengajuan absen terlambat juga memakai swafoto yang dicocokkan dengan wajah referensi.')" />
                    <flux:button class="mt-3 w-full" variant="primary" icon="face-smile" :href="route('face.enroll')" wire:navigate>{{ __('Daftarkan wajah') }}</flux:button>
                @else
                    <div class="mt-4">
                        <flux:textarea wire:model="lateReason" :label="__('Alasan terlambat')" rows="3" data-test="late-reason"
                                       :placeholder="__('Contoh: ban motor bocor di jalan, tiba di kampus pukul 10.15')" />
                    </div>
                    @if ($lateError)
                        <flux:callout icon="exclamation-triangle" color="red" class="mt-3" :text="$lateError" />
                    @endif
                    <div class="mt-3">
                        <x-face-camera mode="verify" action="submitLate" :needs-location="true" :start-label="__('Ambil swafoto & kirim')" wire:key="late-{{ $lateAttempt }}" />
                    </div>
                @endif
                <flux:button variant="ghost" class="mt-2 w-full" wire:click="cancelLate">{{ __('Batal') }}</flux:button>
            @elseif ($lateDates)
                <p class="text-sm text-hutan/70 dark:text-santan/70">{{ __('Datang setelah absen ditutup atau lupa absen? Ajukan dengan swafoto, lokasi, dan alasan, paling lambat :value hari setelahnya.', ['value' => \App\Models\LateAttendanceRequest::MAX_DAYS_BACK]) }}</p>
                <div class="mt-3 grid gap-2">
                    @foreach ($lateDates as $date)
                        <flux:button icon="pencil-square" wire:click="chooseLate('{{ $date->toDateString() }}')" wire:key="ld-{{ $date->toDateString() }}">
                            {{ __('Ajukan untuk :date:value', ['date' => tanggal($date, 'l, j M'), 'value' => $date->isToday() ? __(' (hari ini)') : '']) }}
                        </flux:button>
                    @endforeach
                </div>
            @endif

            @if ($lateRequests->isNotEmpty() && ! $lateDate)
                <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-hutan/50 dark:text-santan/50">{{ __('Pengajuan saya') }}</p>
                <ul class="mt-1 divide-y divide-zinc-100 dark:divide-hutan-800">
                    @foreach ($lateRequests as $request)
                        <li class="py-2 text-sm" wire:key="lr-{{ $request->id }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold">{{ tanggal($request->date, 'l, j M') }}</span>
                                <flux:badge size="sm" :color="$request->status->color()">{{ $request->status->label() }}</flux:badge>
                            </div>
                            <p class="text-xs text-hutan/60 dark:text-santan/60">{{ \Illuminate\Support\Str::limit($request->reason, 90) }}</p>
                            @if ($request->review_note)
                                <p class="mt-0.5 text-xs">{{ __('Catatan :value: :review_note', ['value' => $request->reviewer?->name ?? 'pengajar', 'review_note' => $request->review_note]) }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    @endif
</div>
