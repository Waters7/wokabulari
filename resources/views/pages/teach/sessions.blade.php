<?php

use App\Actions\Sessions\DeleteCancelledSession;
use App\Actions\Sessions\ScheduleSessions;
use App\Enums\SessionStatus;
use App\Http\Requests\LearningSessionRequest;
use App\Models\Classroom;
use App\Models\LearningSession;
use App\Models\User;
use App\Support\BatchArchive;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Sesi belajar')] class extends Component {
    #[Url]
    public string $week = '';

    #[Url]
    public ?int $classroom = null;

    /** Arsip yang dibuka; null = angkatan aktif */
    #[Url(as: 'angkatan')]
    public ?int $batch = null;

    /** Saringan pengajar: 'mine' (sesi saya), 'all' (semua pengajar), atau id pengajar (khusus admin/pimpinan). */
    #[Url]
    public string $show = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $this->batch = BatchArchive::resolve($this->batch, $this->classroom);
        $this->week = $this->week ?: BatchArchive::startDate($this->batch)->startOfWeek()->toDateString();
        // Admin, pimpinan, dan pengajar utama melihat semua sesi; pengajar lain hanya sesinya.
        $this->show = $this->show ?: ($this->canSeeAll() ? 'all' : 'mine');
        $this->resetForm();
    }

    /** Arsip dibuka pada minggu terakhirnya, angkatan aktif pada minggu ini. */
    public function updatedBatch(): void
    {
        $this->classroom = null;
        $this->week = BatchArchive::startDate($this->batch)->startOfWeek()->toDateString();
        $this->show = $this->canSeeAll() ? 'all' : 'mine';
        $this->resetForm();
    }

    protected function seesAll(): bool
    {
        return auth()->user()->can('classroom.manage') || auth()->user()->can('session.view-all');
    }

    /** Boleh melihat semua sesi: admin/pimpinan, atau pengajar utama minimal satu kelas. */
    protected function canSeeAll(): bool
    {
        return $this->seesAll() || $this->classrooms()->contains('teacher_id', auth()->id());
    }

    /** Boleh menetapkan pengajar sesi di kelas ini: admin atau pengajar utama kelas. */
    protected function canAssign(mixed $classroomId): bool
    {
        return $this->seesAll() || $this->classrooms()->firstWhere('id', (int) $classroomId)?->teacher_id === auth()->id();
    }

    protected function classrooms()
    {
        return Classroom::query()->inBatch($this->batch)->managedBy(auth()->user())->with('language')->orderBy('name')->get();
    }

    /** Pengajar yang terdaftar di kelas (pengajar utama + tim). */
    protected function teachersOf(mixed $classroomId): Collection
    {
        $classroom = $this->classrooms()->firstWhere('id', (int) $classroomId);

        return $classroom
            ? $classroom->teachers()->orderBy('name')->get(['users.id', 'users.name'])
            : collect();
    }

    public function updatedFormClassroomId(): void
    {
        $ids = $this->teachersOf($this->form['classroom_id'])->pluck('id');
        if (filled($this->form['teacher_id']) && ! $ids->contains((int) $this->form['teacher_id'])) {
            $this->form['teacher_id'] = $ids->contains(auth()->id()) ? auth()->id() : '';
        }
        $this->form['co_teacher_ids'] = collect($this->form['co_teacher_ids'] ?? [])->filter(fn ($id) => $ids->contains((int) $id))->values()->all();
    }

    protected function resetForm(): void
    {
        $classroomId = $this->classroom ?? $this->classrooms()->first()?->id;
        $this->form = [
            'classroom_id' => $classroomId,
            'teacher_id' => $this->teachersOf($classroomId)->contains('id', auth()->id()) ? auth()->id() : '',
            'co_teacher_ids' => [],
            'date' => today()->toDateString(),
            'start_time' => '08:00',
            'end_time' => '10:00',
            'topic' => '',
            'objectives' => '',
            'repeat' => false,
            'weekdays' => [1, 2, 3, 4, 5],
            'weeks' => 4,
        ];
    }

    public function shift(int $weeks): void
    {
        $this->week = Carbon::parse($this->week)->addWeeks($weeks)->startOfWeek()->toDateString();
    }

    public function create(): void
    {
        $this->authorize('create', LearningSession::class);
        $this->resetValidation();
        $this->editingId = null;
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $session = LearningSession::findOrFail($id);
        $this->authorize('update', $session);
        $this->resetValidation();
        $this->editingId = $id;
        $this->form = [
            'classroom_id' => $session->classroom_id,
            'teacher_id' => $session->teacher_id ?? '',
            'co_teacher_ids' => $session->coTeachers()->pluck('users.id')->map(fn ($id) => (string) $id)->all(),
            'date' => $session->date->toDateString(),
            'start_time' => substr($session->start_time, 0, 5),
            'end_time' => substr($session->end_time, 0, 5),
            'topic' => $session->topic,
            'objectives' => $session->objectives,
            'repeat' => false,
            'weekdays' => [],
            'weeks' => 1,
        ];
        $this->showForm = true;
    }

    public function save(ScheduleSessions $schedule): void
    {
        $this->resetErrorBag();
        $data = $this->editingId ? collect($this->form)->except(['repeat', 'weekdays', 'weeks'])->all() : $this->form;
        $validator = Validator::make($data, LearningSessionRequest::rulesFor(! $this->editingId), [], ['classroom_id' => __('kelas'), 'start_time' => __('jam mulai'), 'end_time' => __('jam selesai'), 'topic' => __('topik'), 'weekdays' => __('hari'), 'weeks' => __('jumlah minggu')]);

        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn ($m, $k) => ['form.'.$k => $m])->all());
        }

        $classroom = $this->classrooms()->firstWhere('id', $this->form['classroom_id']);
        abort_unless($classroom && ! $classroom->isArchived(), 403);

        $teacherId = filled($this->form['teacher_id'] ?? null) ? (int) $this->form['teacher_id'] : null;
        $coTeacherIds = collect($this->form['co_teacher_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        $existing = $this->editingId ? LearningSession::with('coTeachers:id')->find($this->editingId) : null;
        $current = $existing?->teacher_id;
        $currentCo = $existing ? $existing->coTeachers->pluck('id') : collect();
        if (! $this->canAssign($classroom->id)) {
            // Pengajar tim tidak memindahkan sesi ke pengajar lain dan tidak mengubah pendamping.
            $teacherId = $this->editingId ? $current : auth()->id();
            $coTeacherIds = $currentCo;
        } else {
            $team = $this->teachersOf($classroom->id)->pluck('id');
            if ($teacherId && $teacherId !== $current && ! $team->contains($teacherId)) {
                throw ValidationException::withMessages(['form.teacher_id' => __('Pengajar ini tidak terdaftar di kelas tersebut.')]);
            }
            // Pendamping baru harus anggota tim pengajar kelas; pendamping lama boleh tetap.
            if ($coTeacherIds->contains(fn ($id) => ! $team->contains($id) && ! $currentCo->contains($id))) {
                throw ValidationException::withMessages(['form.co_teacher_ids' => __('Pengajar pendamping harus terdaftar di tim pengajar kelas tersebut.')]);
            }
        }

        if ($this->editingId) {
            $session = LearningSession::findOrFail($this->editingId);
            $this->authorize('update', $session);
            $session->update([...collect($validator->validated())->only(['classroom_id', 'date', 'start_time', 'end_time', 'topic', 'objectives'])->all(), 'teacher_id' => $teacherId]);
            $schedule->syncCoTeachers($session, $coTeacherIds->all());
            Flux::toast(variant: 'success', text: __('Sesi diperbarui.'));
        } else {
            $this->authorize('create', LearningSession::class);
            try {
                // Tanpa pilihan pengajar → jatuh ke pengajar utama kelas.
                $created = $schedule->handle($classroom, $validator->validated(), $teacherId, $coTeacherIds->all());
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['form.weekdays' => $e->getMessage()]);
            }
            Flux::toast(variant: 'success', text: __(':count sesi dijadwalkan.', ['count' => $created->count()]));
            $this->week = Carbon::parse($this->form['date'])->startOfWeek()->toDateString();
        }

        $this->showForm = false;
    }

    public function cancel(int $id): void
    {
        $session = LearningSession::findOrFail($id);
        $this->authorize('update', $session);

        if ($session->status !== SessionStatus::Scheduled) {
            Flux::toast(variant: 'danger', text: __('Hanya sesi terjadwal yang bisa dibatalkan.'));

            return;
        }

        $session->update(['status' => SessionStatus::Cancelled]);
        Flux::toast(text: __('Sesi dibatalkan.'));
    }

    public function destroy(int $id, DeleteCancelledSession $delete): void
    {
        $session = LearningSession::findOrFail($id);
        $this->authorize('delete', $session);

        try {
            $delete->handle($session);
        } catch (InvalidArgumentException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        Flux::toast(text: __('Sesi yang dibatalkan sudah dihapus dari jadwal.'));
    }

    public function with(): array
    {
        $start = Carbon::parse($this->week)->startOfWeek();
        $end = $start->copy()->endOfWeek();
        $classrooms = $this->classrooms();
        $seesAll = $this->seesAll();
        $canSeeAll = $seesAll || $classrooms->contains('teacher_id', auth()->id());
        if (! $canSeeAll) {
            $this->show = 'mine';
        }
        $teacherFilter = $canSeeAll && ctype_digit($this->show) ? (int) $this->show : null;
        // Batas lihat: admin/pimpinan semua; pengajar utama semua sesi kelasnya; pengajar lain sesinya saja.
        $visible = LearningSession::query()
            ->whereIn('classroom_id', $classrooms->pluck('id'))
            ->when(! $seesAll, fn ($q) => $q->forTeacher(auth()->user()));

        $sessions = (clone $visible)
            ->with(['classroom.language', 'classroom.batch', 'teacher:id,name', 'coTeachers:id,name'])
            ->withCount(['attendances as present_count' => fn ($q) => $q->whereIn('status', ['present', 'late'])])
            ->when($this->classroom, fn ($q) => $q->where('classroom_id', $this->classroom))
            ->when($this->show === 'mine', fn ($q) => $q->assignedTo(auth()->user()))
            ->when($teacherFilter, fn ($q) => $q->where(fn ($t) => $t->where('teacher_id', $teacherFilter)
                ->orWhereHas('coTeachers', fn ($c) => $c->whereKey($teacherFilter))))
            ->whereDateBetween('date', $start->toDateString(), $end->toDateString())
            ->orderBy('date')->orderBy('start_time')
            ->get()
            ->groupBy(fn ($s) => $s->date->toDateString());

        return [
            'start' => $start,
            'days' => collect(range(0, 6))->map(fn ($i) => $start->copy()->addDays($i)),
            'sessions' => $sessions,
            'classrooms' => $classrooms,
            'archive' => $archive = new BatchArchive(auth()->user(), $this->batch),
            'readOnly' => $archive->selected !== null,
            'canSeeAll' => $canSeeAll,
            // Saring per pengajar yang punya sesi dalam batas lihat ini.
            'teacherOptions' => $canSeeAll
                ? User::query()->where(fn ($q) => $q
                    ->whereIn('id', (clone $visible)->whereNotNull('teacher_id')->select('teacher_id'))
                    ->orWhereIn('id', DB::table('learning_session_teacher')->whereIn('learning_session_id', (clone $visible)->select('id'))->select('user_id')))
                    ->orderBy('name')->get(['id', 'name'])
                : collect(),
            'canAssignTeacher' => $this->showForm && $this->canAssign($this->form['classroom_id'] ?? null),
            'formTeachers' => $this->showForm ? $this->teachersOf($this->form['classroom_id'] ?? null) : collect(),
            'weekdayNames' => [1 => __('Sen'), 2 => __('Sel'), 3 => __('Rab'), 4 => __('Kam'), 5 => __('Jum'), 6 => __('Sab'), 7 => __('Min')],
        ];
    }
}; ?>

<div>
    <x-page-header :title="__('Sesi belajar')" :subtitle="__('Jadwal sesi, kode kehadiran, materi, dan penilaian per sesi.')">
        <x-slot:actions>
            @if (! $readOnly && auth()->user()->can('create', App\Models\LearningSession::class))
                <flux:button variant="primary" icon="plus" wire:click="create">{{ __('Jadwalkan sesi') }}</flux:button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-batch-filter :archive="$archive" />

    <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-2">
            <flux:button size="sm" variant="ghost" icon="chevron-left" wire:click="shift(-1)" :aria-label="__('Minggu sebelumnya')" />
            <p class="font-display text-lg font-bold">{{ tanggal($start, 'j M') }} – {{ tanggal($start->copy()->endOfWeek()) }}</p>
            <flux:button size="sm" variant="ghost" icon="chevron-right" wire:click="shift(1)" :aria-label="__('Minggu berikutnya')" />
        </div>
        <div @class(['gap-2 sm:flex sm:max-w-lg sm:flex-1 sm:justify-end', 'grid grid-cols-2' => $canSeeAll])>
            @if ($canSeeAll)
                <flux:select wire:model.live="show" :aria-label="__('Saring pengajar')" class="sm:max-w-56">
                    <flux:select.option value="all">{{ __('Semua pengajar') }}</flux:select.option>
                    <flux:select.option value="mine">{{ __('Sesi saya') }}</flux:select.option>
                    @foreach ($teacherOptions as $t)
                        <flux:select.option :value="(string) $t->id">{{ $t->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <flux:select wire:model.live="classroom" :aria-label="__('Saring kelas')" class="sm:max-w-xs">
                <flux:select.option value="">{{ __('Semua kelas saya') }}</flux:select.option>
                @foreach ($classrooms as $c)
                    <flux:select.option :value="$c->id">{{ $c->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    @if ($show === 'mine')
        <p class="mb-3 text-sm text-hutan/70 dark:text-santan/70">{{ __('Menampilkan sesi yang dijadwalkan untuk Anda.') }}</p>
    @endif

    <div class="space-y-4">
        @foreach ($days as $day)
            @php($daySessions = $sessions[$day->toDateString()] ?? collect())
            @continue($daySessions->isEmpty() && $day->isWeekend())
            <section wire:key="day-{{ $day->toDateString() }}">
                <h2 @class(['mb-2 text-sm font-bold uppercase tracking-wide', 'text-woka' => $day->isToday(), 'text-hutan/60 dark:text-santan/60' => ! $day->isToday()])>
                    {{ tanggal($day, 'l, j M') }} @if ($day->isToday()) {{ __('· Hari ini') }} @endif
                </h2>
                @forelse ($daySessions as $session)
                    <x-card class="mb-2" wire:key="s-{{ $session->id }}">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <a href="{{ route('teach.sessions.show', $session) }}" wire:navigate class="min-w-0 flex-1">
                                <p class="text-xs font-semibold text-hutan/60 dark:text-santan/60">{{ $session->timeRange() }} · {{ $session->classroom->language->flag() }} {{ $session->classroom->label() }}</p>
                                <p class="font-display text-lg font-bold hover:text-woka">{{ $session->topic }}</p>
                                <p @class(['mt-0.5 flex items-center gap-1.5 text-sm font-medium', 'text-hutan/80 dark:text-santan/80' => $session->teacher, 'text-amber-700 dark:text-amber-400' => ! $session->teacher])>
                                    <flux:icon.user class="size-4 shrink-0" />
                                    <span class="truncate">{{ $session->teacher?->name ?? __('Pengajar belum ditentukan') }}</span>
                                    @if ($session->teacher_id === auth()->id())
                                        <span class="shrink-0 rounded-full bg-woka/10 px-2 py-0.5 text-xs font-semibold text-woka dark:bg-woka-light/15 dark:text-woka-light">{{ __('Anda') }}</span>
                                    @endif
                                </p>
                                @if ($session->coTeachers->isNotEmpty())
                                    <p class="mt-0.5 flex items-start gap-1.5 text-xs text-hutan/70 dark:text-santan/70">
                                        <flux:icon.user-group class="mt-px size-4 shrink-0" />
                                        <span>{{ __('Pendamping: :value', ['value' => $session->coTeachers->pluck('name')->implode(', ')]) }}@if ($session->coTeachers->contains('id', auth()->id()))
                                            <span class="ml-1 inline-block rounded-full bg-woka/10 px-2 py-0.5 font-semibold text-woka dark:bg-woka-light/15 dark:text-woka-light">{{ __('Anda') }}</span>@endif</span>
                                    </p>
                                @endif
                                <div class="mt-1 flex flex-wrap items-center gap-2">
                                    <x-status-badge :status="$session->status" />
                                    @if (in_array($session->status, [SessionStatus::Ongoing, SessionStatus::Completed], true))
                                        <span class="text-xs text-hutan/70 dark:text-santan/70">{{ __(':present_count hadir', ['present_count' => $session->present_count]) }}</span>
                                    @endif
                                </div>
                            </a>
                            <div class="flex shrink-0 items-center gap-1">
                                <flux:button size="sm" variant="primary" icon:trailing="arrow-right" :href="route('teach.sessions.show', $session)" wire:navigate>{{ __('Buka') }}</flux:button>
                                @if ($readOnly)
                                    {{-- Arsip: hanya bisa dibuka --}}
                                @elseif ($session->status === SessionStatus::Scheduled)
                                    <flux:dropdown align="end">
                                        <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" :aria-label="__('Aksi')" />
                                        <flux:menu>
                                            <flux:menu.item icon="pencil-square" wire:click="edit({{ $session->id }})">{{ __('Ubah') }}</flux:menu.item>
                                            <flux:menu.item icon="x-circle" variant="danger" wire:click="cancel({{ $session->id }})" wire:confirm="{{ __('Batalkan sesi ini?') }}">{{ __('Batalkan') }}</flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                @elseif ($session->status === SessionStatus::Cancelled)
                                    @can('delete', $session)
                                        <flux:dropdown align="end">
                                            <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" :aria-label="__('Aksi')" />
                                            <flux:menu>
                                                <flux:menu.item icon="trash" variant="danger" wire:click="destroy({{ $session->id }})" wire:confirm="{{ __('Hapus sesi yang dibatalkan ini dari jadwal?') }}">{{ __('Hapus sesi') }}</flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    @endcan
                                @endif
                            </div>
                        </div>
                    </x-card>
                @empty
                    <p class="rounded-xl border border-dashed border-woka-100 px-4 py-3 text-sm text-hutan/50 dark:text-santan/50 dark:border-hutan-800">{{ __('Tidak ada sesi.') }}</p>
                @endforelse
            </section>
        @endforeach
    </div>

    <flux:modal wire:model.self="showForm" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Ubah sesi') : __('Jadwalkan sesi') }}</flux:heading>
            <flux:select wire:model.live="form.classroom_id" :label="__('Kelas')">
                @foreach ($classrooms as $c)
                    <flux:select.option :value="$c->id">{{ $c->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            @if ($canAssignTeacher)
                <flux:select wire:model="form.teacher_id" :label="__('Pengajar')" :description="__('Sesi hanya tampil di jadwal pengajar ini (dan pengajar utama kelas).')">
                    <flux:select.option value="">{{ __('— Belum ditentukan —') }}</flux:select.option>
                    @foreach ($formTeachers as $t)
                        <flux:select.option :value="$t->id">{{ $t->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                @if ($formTeachers->count() > 1)
                    <flux:checkbox.group wire:model="form.co_teacher_ids" :label="__('Pengajar pendamping (opsional)')" :description="__('Pendamping ikut melihat dan membuka sesi ini: kode presensi, dokumentasi, dan penilaian.')">
                        <div class="max-h-48 space-y-2 overflow-y-auto rounded-xl border border-woka-100 p-3 dark:border-hutan-800">
                            @foreach ($formTeachers as $t)
                                <flux:checkbox :value="(string) $t->id" :label="$t->name" />
                            @endforeach
                        </div>
                    </flux:checkbox.group>
                    <flux:error name="form.co_teacher_ids" />
                @endif
            @endif
            <flux:input wire:model="form.date" type="date" :label="$form['repeat'] ? __('Mulai tanggal') : __('Tanggal')" />
            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="form.start_time" type="time" :label="__('Jam mulai')" />
                <flux:input wire:model="form.end_time" type="time" :label="__('Jam selesai')" />
            </div>
            <flux:input wire:model="form.topic" :label="__('Topik')" :placeholder="__('Contoh: Percakapan di ruang perawatan')" />
            <flux:textarea wire:model="form.objectives" :label="__('Tujuan pembelajaran')" rows="2" />

            @unless ($editingId)
                <flux:switch wire:model.live="form.repeat" :label="__('Jadwal berulang')" />
                @if ($form['repeat'])
                    <div class="space-y-3 rounded-xl bg-santan p-3 dark:bg-hutan-950">
                        <flux:checkbox.group wire:model="form.weekdays" :label="__('Hari')" variant="pills">
                            @foreach ($weekdayNames as $num => $name)
                                <flux:checkbox :value="$num" :label="$name" />
                            @endforeach
                        </flux:checkbox.group>
                        <flux:error name="form.weekdays" />
                        <flux:input wire:model="form.weeks" type="number" min="1" max="26" :label="__('Selama (minggu)')" />
                    </div>
                @endif
            @endunless

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
