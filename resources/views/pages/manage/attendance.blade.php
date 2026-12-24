<?php

use App\Actions\Attendance\ApproveDailyAttendance;
use App\Actions\Attendance\ReviewLateAttendance;
use App\Enums\AttendanceStatus;
use App\Http\Requests\DailyAttendanceRequest;
use App\Models\Classroom;
use App\Models\DailyAttendance;
use App\Models\LateAttendanceRequest;
use App\Models\User;
use App\Support\BatchArchive;
use Flux\Flux;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Absen harian peserta')] class extends Component {
    #[Url]
    public string $date = '';

    #[Url]
    public ?int $classroom = null;

    /** Arsip yang dibuka; null = angkatan aktif */
    #[Url(as: 'angkatan')]
    public ?int $batch = null;

    #[Url]
    public string $filter = '';

    public ?int $markUserId = null;

    public string $markStatus = 'present';

    public string $markNote = '';

    public ?int $detailId = null;

    public bool $showMark = false;

    public bool $showDetail = false;

    /** Tinjauan pengajuan absen terlambat. */
    public ?int $reviewId = null;

    public bool $reviewApprove = true;

    public string $reviewNote = '';

    public bool $showReview = false;

    public function openReview(int $id, bool $approve): void
    {
        $request = LateAttendanceRequest::query()->with('user')->findOrFail($id);
        $this->authorize('review', $request);
        $this->resetErrorBag();
        $this->reviewId = $id;
        $this->reviewApprove = $approve;
        $this->reviewNote = '';
        $this->showReview = true;
    }

    public function review(ReviewLateAttendance $review): void
    {
        $request = LateAttendanceRequest::query()->with('user')->findOrFail($this->reviewId);
        $this->authorize('review', $request);
        $this->resetErrorBag();

        try {
            $review->handle($request, auth()->user(), $this->reviewApprove, $this->reviewNote);
        } catch (\InvalidArgumentException $e) {
            $this->addError('reviewNote', $e->getMessage());

            return;
        }

        $this->showReview = false;
        Flux::toast(variant: 'success', text: $this->reviewApprove
            ? __('Disetujui. Absen :request tercatat Terlambat.', ['request' => $request->user->name])
            : __('Pengajuan :request ditolak.', ['request' => $request->user->name]));
    }

    public function mount(): void
    {
        $this->batch = BatchArchive::resolve($this->batch, $this->classroom);
        $this->date = $this->date ?: BatchArchive::startDate($this->batch)->toDateString();
        $this->classroom ??= $this->classrooms()->first()?->id;
    }

    /** Arsip dibuka pada hari terakhirnya, angkatan aktif pada hari ini. */
    public function updatedBatch(): void
    {
        $this->date = BatchArchive::startDate($this->batch)->toDateString();
        $this->classroom = $this->classrooms()->first()?->id;
    }

    protected function classrooms()
    {
        return Classroom::query()->inBatch($this->batch)->managedBy(auth()->user())->with('language')->orderBy('name')->get();
    }

    public function openMark(int $userId): void
    {
        $this->resetValidation();
        $this->markUserId = $userId;
        $this->markStatus = AttendanceStatus::Present->value;
        $this->markNote = '';
        $this->showMark = true;
    }

    public function openDetail(int $id): void
    {
        $this->detailId = $id;
        $this->showDetail = true;
    }

    public function mark(ApproveDailyAttendance $approve): void
    {
        $participant = User::query()->participants()->findOrFail($this->markUserId);
        $this->authorize('approve', [DailyAttendance::class, $participant]);

        $this->resetErrorBag();
        $validator = Validator::make(['status' => $this->markStatus, 'note' => $this->markNote], DailyAttendanceRequest::approvalRules(), [], ['note' => __('alasan')]);
        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn ($m, $k) => ['mark'.ucfirst($k) => $m])->all());
        }

        $approve->handle(auth()->user(), $participant, $this->date, AttendanceStatus::from($this->markStatus), $this->markNote);

        $this->showMark = false;
        Flux::toast(variant: 'success', text: __('Absen :participant ditandai.', ['participant' => $participant->name]));
    }

    public function with(): array
    {
        $classrooms = $this->classrooms();
        $classroom = $classrooms->firstWhere('id', $this->classroom);

        $participants = $classroom
            ? $classroom->participants()->with('profile')->orderBy('name')->get()
            : collect();

        $records = DailyAttendance::query()
            ->whereIn('user_id', $participants->pluck('id'))
            ->whereDate('date', $this->date)
            ->with('approver')
            ->get()
            ->keyBy('user_id');

        $rows = $participants->map(fn ($p) => ['user' => $p, 'record' => $records->get($p->id)])
            ->filter(fn ($row) => match ($this->filter) {
                'missing' => $row['record'] === null,
                'rejected' => $row['record']?->status === AttendanceStatus::Rejected,
                'late' => $row['record']?->status === AttendanceStatus::Late,
                default => true,
            });

        // Pengajuan absen terlambat yang menunggu, dari peserta semua kelas yang dikelola pengguna.
        $managedParticipants = \Illuminate\Support\Facades\DB::table('classroom_user')->whereIn('classroom_id', $classrooms->pluck('id'))->pluck('user_id');
        $lateRequests = LateAttendanceRequest::query()->pending()->whereIn('user_id', $managedParticipants)
            ->with('user:id,name')->orderBy('date')->orderBy('created_at')->get()
            ->filter(fn (LateAttendanceRequest $request) => auth()->user()->can('review', $request));

        return [
            'lateRequests' => $lateRequests,
            'reviewing' => $this->reviewId ? LateAttendanceRequest::with('user:id,name')->find($this->reviewId) : null,
            'classrooms' => $classrooms,
            'archive' => new BatchArchive(auth()->user(), $this->batch),
            'rows' => $rows,
            'summary' => [
                'total' => $participants->count(),
                'present' => $records->filter(fn ($r) => $r->status->countsAsAttended())->count(),
                'rejected' => $records->where('status', AttendanceStatus::Rejected)->count(),
                'missing' => $participants->count() - $records->count(),
            ],
            'detail' => $this->detailId ? DailyAttendance::with('user')->find($this->detailId) : null,
            'statuses' => AttendanceStatus::manualOptions(),
        ];
    }
}; ?>

<div>
    <x-page-header :title="__('Absen harian peserta')" :subtitle="__('Pantau absen wajah + lokasi, tinjau yang ditolak, dan tandai manual dengan alasan.')" />

    <x-batch-filter :archive="$archive" />

    <div class="mb-4 grid gap-2 sm:grid-cols-3">
        <flux:input type="date" wire:model.live="date" />
        <flux:select wire:model.live="classroom">
            @foreach ($classrooms as $c)
                <flux:select.option :value="$c->id">{{ $c->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="filter">
            <flux:select.option value="">{{ __('Semua peserta') }}</flux:select.option>
            <flux:select.option value="missing">{{ __('Belum absen') }}</flux:select.option>
            <flux:select.option value="rejected">{{ __('Ditolak') }}</flux:select.option>
            <flux:select.option value="late">{{ __('Terlambat') }}</flux:select.option>
        </flux:select>
    </div>

    @if ($lateRequests->isNotEmpty())
        <x-card class="mb-4" data-test="late-requests">
            <div class="mb-3 flex items-center gap-2">
                <flux:icon.clock class="size-5 text-kunyit" />
                <p class="font-display text-lg font-bold">{{ __('Pengajuan absen terlambat') }}</p>
                <flux:badge size="sm" color="amber">{{ __(':count menunggu', ['count' => $lateRequests->count()]) }}</flux:badge>
            </div>
            <ul class="space-y-3">
                @foreach ($lateRequests as $request)
                    <li class="flex gap-3 rounded-xl bg-zinc-50 p-3 ring-1 ring-zinc-200/70 dark:bg-hutan-900 dark:ring-hutan-800" wire:key="lr-{{ $request->id }}">
                        @if ($url = $request->selfieUrl())
                            <a href="{{ $url }}" target="_blank" rel="noopener" class="shrink-0">
                                <img src="{{ $url }}" alt="{{ __('Swafoto :name', ['name' => $request->user->name]) }}" class="size-16 rounded-lg object-cover" loading="lazy">
                            </a>
                        @endif
                        <div class="min-w-0 flex-1 text-sm">
                            <p class="font-semibold">{{ $request->user->name }}</p>
                            <p class="text-xs text-hutan/60 dark:text-santan/60">
                                {{ __('Absen :date · diajukan :date_b :time :value', ['date' => tanggal($request->date, 'l, j M'), 'date_b' => tanggal($request->created_at, 'j M'), 'time' => jam($request->created_at), 'value' => $request->distance_m !== null ? '· '.angka($request->distance_m).' m dari kelas' : '']) }}
                            </p>
                            <p class="mt-1 break-words">{{ $request->reason }}</p>
                            @foreach ($request->warnings ?? [] as $warning)
                                <p class="mt-1 flex items-start gap-1 text-xs font-semibold text-rica" data-test="late-warning-flag">
                                    <flux:icon.exclamation-triangle variant="micro" class="mt-0.5 shrink-0" /> {{ $warning }}
                                </p>
                            @endforeach
                            <div class="mt-2 flex flex-wrap gap-2">
                                <flux:button size="sm" variant="primary" icon="check" wire:click="openReview({{ $request->id }}, true)">{{ __('Setujui') }}</flux:button>
                                <flux:button size="sm" variant="danger" icon="x-mark" wire:click="openReview({{ $request->id }}, false)">{{ __('Tolak') }}</flux:button>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <x-stat :label="__('Peserta')" :value="$summary['total']" icon="user-group" />
        <x-stat :label="__('Hadir')" :value="$summary['present']" icon="check-circle" />
        <x-stat :label="__('Ditolak')" :value="$summary['rejected']" icon="x-circle" tone="rica" />
        <x-stat :label="__('Belum absen')" :value="$summary['missing']" icon="clock" tone="kunyit" />
    </div>

    @if ($classrooms->isEmpty())
        <x-empty-state icon="building-library" :title="__('Tidak ada kelas aktif')" />
    @else
        <div class="table-scroll">
            <table>
                <thead><tr><th>{{ __('Peserta') }}</th><th>{{ __('Jam') }}</th><th>{{ __('Status') }}</th><th>{{ __('Jarak') }}</th><th>{{ __('Wajah') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php($record = $row['record'])
                        <tr wire:key="r-{{ $row['user']->id }}">
                            <td class="font-semibold">{{ $row['user']->name }}</td>
                            <td>{{ $record?->checked_in_at ? jam($record->checked_in_at) : '–' }}</td>
                            <td>
                                @if ($record)
                                    <x-status-badge :status="$record->status" />
                                    @if ($record->status === AttendanceStatus::Rejected)
                                        <span class="block max-w-56 text-xs text-rica">{{ $record->reject_reason }}</span>
                                    @elseif ($record->approval_note)
                                        <span class="block max-w-56 text-xs text-hutan/60 dark:text-santan/60">{{ __('Manual: :approval_note (:name)', ['approval_note' => $record->approval_note, 'name' => $record->approver?->name]) }}</span>
                                    @endif
                                @else
                                    <flux:badge size="sm" color="zinc">{{ __('Belum absen') }}</flux:badge>
                                @endif
                            </td>
                            <td>{{ $record?->distance_m !== null ? angka($record->distance_m).' m' : '–' }}</td>
                            <td>{{ $record?->face_distance !== null ? angka($record->face_distance, 2) : '–' }}</td>
                            <td class="whitespace-nowrap text-end">
                                @if ($record?->selfie_path)
                                    <flux:button size="sm" variant="ghost" icon="photo" wire:click="openDetail({{ $record->id }})" :aria-label="__('Lihat selfie')" />
                                @endif
                                @if (! $record || ! $record->isAttended())
                                    @unless ($archive->selected)
                                        <flux:button size="sm" icon="pencil-square" wire:click="openMark({{ $row['user']->id }})">{{ __('Tandai') }}</flux:button>
                                    @endunless
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty-state :title="__('Tidak ada data untuk filter ini')" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    <flux:modal wire:model.self="showMark" class="w-full max-w-md">
        <form wire:submit="mark" class="space-y-4">
            <flux:heading size="lg">{{ __('Tandai absen manual') }}</flux:heading>
            <flux:text>{{ __('Tanggal :date. Penandaan manual tercatat di log audit.', ['date' => tanggal_panjang($date)]) }}</flux:text>
            <flux:select wire:model="markStatus" :label="__('Status')">
                @foreach ($statuses as $status)
                    <flux:select.option :value="$status->value">{{ $status->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:textarea wire:model="markNote" :label="__('Alasan')" rows="2" :placeholder="__('Contoh: kamera HP rusak, sudah dicek langsung di kelas')" />
            <flux:error name="markNote" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model.self="showReview" class="w-full max-w-md">
        <form wire:submit="review" class="space-y-4">
            <flux:heading size="lg">{{ $reviewApprove ? __('Setujui absen terlambat') : __('Tolak absen terlambat') }}</flux:heading>
            @if ($reviewing)
                <flux:text>
                    {{ $reviewing->user->name }} · {{ tanggal_panjang($reviewing->date) }}.
                    {{ $reviewApprove ? __('Absen tanggal itu akan tercatat Terlambat (poin terlambat berlaku).') : __('Absen tanggal itu tidak diubah (tetap Alpa bila belum absen).') }}
                </flux:text>
            @endif
            <flux:textarea wire:model="reviewNote" :label="$reviewApprove ? __('Catatan (opsional)') : __('Alasan penolakan')" rows="2"
                           :placeholder="$reviewApprove ? __('Contoh: sudah dicek, hadir di kelas sejak 10.15') : __('Contoh: alasan tidak dapat diterima')" />
            <flux:error name="reviewNote" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                <flux:button type="submit" :variant="$reviewApprove ? 'primary' : 'danger'">{{ $reviewApprove ? __('Setujui') : __('Tolak') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model.self="showDetail" class="w-full max-w-sm">
        @if ($detail)
            <flux:heading size="lg">{{ $detail->user->name }}</flux:heading>
            <img src="{{ $detail->selfieUrl() }}" alt="{{ __('Selfie absen') }}" class="mt-3 w-full rounded-xl">
            <dl class="mt-3 space-y-1 text-sm">
                <div class="flex justify-between"><dt>{{ __('Jam') }}</dt><dd>{{ __(':time WITA', ['time' => jam($detail->checked_in_at)]) }}</dd></div>
                <div class="flex justify-between"><dt>{{ __('Akurasi GPS') }}</dt><dd>{{ $detail->accuracy_m !== null ? angka($detail->accuracy_m).' m' : '–' }}</dd></div>
                <div class="flex justify-between"><dt>{{ __('Jarak ke kelas') }}</dt><dd>{{ $detail->distance_m !== null ? angka($detail->distance_m).' m' : '–' }}</dd></div>
                <div class="flex justify-between"><dt>{{ __('Skor wajah') }}</dt><dd>{{ $detail->face_distance !== null ? angka($detail->face_distance, 3) : '–' }}</dd></div>
                <div class="flex justify-between"><dt>{{ __('Percobaan') }}</dt><dd>{{ $detail->attempts }}×</dd></div>
            </dl>
        @endif
    </flux:modal>
</div>
