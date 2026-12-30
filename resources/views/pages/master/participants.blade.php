<?php

use App\Actions\Classrooms\AssignParticipants;
use App\Actions\Classrooms\DistributeParticipants;
use App\Actions\Dorm\AssignRooms;
use App\Actions\Dorm\SetDormResidency;
use App\Actions\Participants\DeleteParticipants;
use App\Actions\Participants\ImportParticipants;
use App\Actions\Participants\RestoreParticipants;
use App\Actions\Participants\SaveParticipant;
use App\Actions\Participants\SetParticipantGender;
use App\Actions\Participants\SetParticipantPassword;
use App\Enums\Gender;
use App\Enums\GuardianRelationship;
use App\Http\Requests\BulkClassroomRequest;
use App\Http\Requests\BulkDormRequest;
use App\Http\Requests\ParticipantPasswordRequest;
use App\Http\Requests\ParticipantRequest;
use App\Imports\ParticipantRowsImport;
use App\Livewire\Concerns\WithCrudModal;
use App\Models\Batch;
use App\Models\Classroom;
use App\Models\DormRoom;
use App\Models\User;
use App\Support\BatchArchive;
use App\Support\Phone;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;

new #[Title('Peserta')] class extends Component {
    use WithCrudModal, WithFileUploads;

    #[Url]
    public ?int $classroom = null;

    /** Arsip yang dibuka; null = angkatan aktif dan peserta yang belum punya kelas */
    #[Url(as: 'angkatan')]
    public ?int $batch = null;

    #[Url]
    public string $status = '';

    public bool $showImport = false;

    public $importFile = null;

    public ?int $importClassroom = null;

    /** @var array<string, mixed>|null */
    public ?array $importResult = null;

    /** @var list<int|string> Peserta terpilih untuk aksi massal */
    public array $selected = [];

    public bool $showBulkClass = false;

    public string $bulkClassMode = 'single';

    public ?int $bulkClassroom = null;

    /** @var list<int|string> */
    public array $bulkClassrooms = [];

    public bool $showBulkDorm = false;

    public string $bulkDormMode = 'auto';

    public ?int $bulkRoom = null;

    public string $bulkGender = '';

    public bool $showPassword = false;

    /** @var list<int> Peserta yang kata sandinya sedang diatur */
    public array $passwordTargets = [];

    public string $passwordMode = 'default';

    public string $newPassword = '';

    public bool $passwordMustChange = true;

    public function mount(): void
    {
        $this->batch = $this->status === 'no_class' ? null : BatchArchive::resolve($this->batch, $this->classroom);
    }

    protected function modelClass(): string
    {
        return User::class;
    }

    protected function defaults(): array
    {
        return [
            'name' => '', 'username' => '', 'email' => '', 'phone' => '', 'is_active' => true,
            'classroom_id' => $this->classroom, 'school_name' => '', 'major' => '', 'gender' => '',
            'birth_date' => '', 'allergies' => '', 'medical_history' => '', 'emergency_contact_name' => '',
            'emergency_contact_phone' => '', 'guardian_name' => '', 'guardian_relationship' => '', 'guardian_phone' => '',
            'lives_in_dorm' => true, 'target_exam' => '', 'target_score' => '',
        ];
    }

    protected function formRules(): array
    {
        $user = $this->editingId ? User::find($this->editingId) : null;
        $rules = ParticipantRequest::rulesFor($user);
        // Nomor HP dinormalisasi sebelum dicek keunikannya
        $rules['phone'] = ['nullable', 'string', 'max:20'];

        return $rules;
    }

    protected function labels(): array
    {
        return ['name' => __('nama'), 'username' => 'NIS', 'phone' => __('nomor HP'), 'classroom_id' => __('kelas'), 'school_name' => __('asal sekolah'),
            'guardian_name' => 'nama orang tua/wali', 'guardian_phone' => 'HP orang tua/wali', 'guardian_relationship' => 'hubungan'];
    }

    protected function fillFrom(Model $model): array
    {
        $profile = $model->profile;
        $batch = Batch::current();

        return [
            'name' => $model->name,
            'username' => $model->username,
            'email' => $model->email,
            'phone' => $model->phone ? Phone::display($model->phone) : '',
            'is_active' => $model->is_active,
            'classroom_id' => $model->classrooms()->when($batch, fn ($q) => $q->where('batch_id', $batch->id))->value('classrooms.id'),
            'school_name' => $profile?->school_name,
            'major' => $profile?->major,
            'gender' => $profile?->gender?->value ?? '',
            'birth_date' => $profile?->birth_date?->toDateString() ?? '',
            'allergies' => $profile?->allergies,
            'medical_history' => $profile?->medical_history,
            'emergency_contact_name' => $profile?->emergency_contact_name,
            'emergency_contact_phone' => $profile?->emergency_contact_phone ? Phone::display($profile->emergency_contact_phone) : '',
            'guardian_name' => $profile?->guardian_name,
            'guardian_relationship' => $profile?->guardian_relationship?->value ?? '',
            'guardian_phone' => $profile?->guardian_phone ? Phone::display($profile->guardian_phone) : '',
            'lives_in_dorm' => $profile?->lives_in_dorm ?? true,
            'target_exam' => $profile?->target_exam,
            'target_score' => $profile?->target_score,
        ];
    }

    protected function persist(array $data, ?Model $model): void
    {
        $phone = Phone::normalize($data['phone'] ?? null);

        if ($phone && User::query()->where('phone', $phone)->when($model, fn ($q) => $q->whereKeyNot($model->id))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['form.phone' => __('Nomor HP sudah dipakai akun lain.')]);
        }

        try {
            app(SaveParticipant::class)->handle($data, $model);
        } catch (InvalidArgumentException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(['form.name' => $e->getMessage()]);
        }
    }

    protected function findModel(int $id): Model
    {
        return User::query()->participants()->findOrFail($id);
    }

    /** Hapus satu peserta (bisa dipulihkan dari filter Terhapus). */
    public function delete(int $id): void
    {
        $user = $this->findModel($id);
        $this->authorize('delete', $user);

        app(DeleteParticipants::class)->handle(collect([$user]), auth()->user());
        Flux::toast(variant: 'success', text: __(':user dihapus. Bisa dipulihkan dari filter Terhapus.', ['user' => $user->name]));
    }

    /** Hapus semua peserta terpilih sekaligus. */
    public function deleteSelected(DeleteParticipants $delete): void
    {
        abort_unless(auth()->user()->can('participant.manage'), 403);

        $count = $delete->handle($this->selectedParticipants(), auth()->user());
        $this->reset('selected');
        Flux::toast(variant: 'success', text: __(':count peserta dihapus. Bisa dipulihkan dari filter Terhapus.', ['count' => $count]));
    }

    public function restore(int $id, RestoreParticipants $restore): void
    {
        $user = User::query()->participants()->onlyTrashed()->findOrFail($id);
        $this->authorize('restore', $user);

        $this->notifyRestore($restore->handle(collect([$user]), auth()->user()));
    }

    public function restoreSelected(RestoreParticipants $restore): void
    {
        abort_unless(auth()->user()->can('participant.manage'), 403);

        $trashed = User::query()->participants()->onlyTrashed()->whereIn('id', $this->selected)->orderBy('name')->get();
        $this->notifyRestore($restore->handle($trashed, auth()->user()));
        $this->reset('selected');
    }

    /** @param array{restored: int, failed: list<string>} $result */
    protected function notifyRestore(array $result): void
    {
        if ($result['restored'] > 0) {
            Flux::toast(variant: 'success', text: __(':restored peserta dipulihkan. Atur ulang kamar asrama bila perlu.', ['restored' => $result['restored']]));
        }

        if ($result['failed'] !== []) {
            Flux::toast(variant: 'danger', text: implode(' ', $result['failed']));
        }
    }

    /** Filter Terhapus hanya untuk pengelola peserta. */
    protected function showingDeleted(): bool
    {
        return $this->status === 'deleted' && auth()->user()->can('participant.manage');
    }

    /** Buka form atur kata sandi: satu peserta ($id) atau peserta terpilih. */
    public function openPassword(?int $id = null): void
    {
        abort_unless(auth()->user()->can('participant.manage'), 403);

        if ($id !== null) {
            $this->authorize('update', $this->findModel($id));
        }

        $this->resetErrorBag();
        $this->passwordTargets = $id !== null ? [$id] : array_map('intval', $this->selected);
        $this->passwordMode = 'default';
        $this->newPassword = '';
        $this->passwordMustChange = true;
        $this->showPassword = $this->passwordTargets !== [];
    }

    public function applyPassword(SetParticipantPassword $setPassword): void
    {
        abort_unless(auth()->user()->can('participant.manage'), 403);
        $data = $this->validateBulk(ParticipantPasswordRequest::rulesFor(), ParticipantPasswordRequest::messagesFor(), [
            'user_ids' => $this->passwordTargets, 'mode' => $this->passwordMode,
            'password' => $this->newPassword, 'must_change' => $this->passwordMustChange,
        ], ParticipantPasswordRequest::attributesFor());

        $custom = $data['mode'] === 'custom';
        $mustChange = ! $custom || $data['must_change'];

        try {
            $count = $setPassword->handle($data['user_ids'], $custom ? $data['password'] : null, $mustChange, auth()->user());
        } catch (InvalidArgumentException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        $who = $count === 1 ? User::query()->find($data['user_ids'][0])?->name : jumlah(':count peserta', $count, ['count' => $count]);
        $message = ($custom ? __('Kata sandi baru :who disimpan', ['who' => $who]) : __('Kata sandi :who dikembalikan ke sandi awal', ['who' => $who]))
            .($mustChange ? __('; wajib diganti saat login berikutnya.') : '.');

        // Kosongkan pilihan bila yang diatur adalah peserta terpilih (aksi massal).
        if ($this->selected !== [] && array_map('intval', $this->selected) == $this->passwordTargets) {
            $this->reset('selected');
        }

        $this->showPassword = false;
        $this->reset('newPassword', 'passwordTargets');
        Flux::toast(variant: 'success', text: $message);
    }

    public function openImport(): void
    {
        $this->authorize('create', User::class);
        $this->reset('importFile', 'importResult');
        $this->importClassroom = $this->classroom;
        $this->showImport = true;
    }

    public function import(ImportParticipants $importer): void
    {
        $this->authorize('create', User::class);

        $this->validate([
            'importFile' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
            'importClassroom' => ['nullable', 'exists:classrooms,id'],
        ], [], ['importFile' => __('berkas'), 'importClassroom' => __('kelas')]);

        $reader = new ParticipantRowsImport;
        Excel::import($reader, $this->importFile->getRealPath(), null, $this->readerType());

        try {
            $result = $importer->handle($reader->rows, $this->importClassroom ? Classroom::find($this->importClassroom) : null);
        } catch (InvalidArgumentException $e) {
            $this->addError('importFile', $e->getMessage());

            return;
        }

        activity('peserta')->causedBy(auth()->user())->withProperties(['ringkasan' => $result->summary()])->log('Import peserta');

        $this->importResult = [
            'summary' => $result->summary(),
            'warnings' => $result->warnings,
            'notes' => $result->notes,
        ];
        $this->importFile = null;

        Flux::toast(variant: 'success', text: $result->summary());
    }

    protected function readerType(): ?string
    {
        return match (strtolower($this->importFile->getClientOriginalExtension())) {
            'csv', 'txt' => \Maatwebsite\Excel\Excel::CSV,
            'xls' => \Maatwebsite\Excel\Excel::XLS,
            default => \Maatwebsite\Excel\Excel::XLSX,
        };
    }

    public function updatingClassroom(): void
    {
        $this->resetPage();
    }

    /** Peserta yang belum punya kelas tidak ada di arsip mana pun. */
    public function updatedStatus(): void
    {
        if ($this->status === 'no_class') {
            $this->batch = null;
        }
    }

    public function updatedBatch(): void
    {
        $this->reset('classroom', 'selected');
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
        // Pilihan lama tidak dibawa saat pindah ke/dari daftar Terhapus.
        $this->reset('selected');
    }

    protected function filteredQuery(): Builder
    {
        return User::query()
            ->participants()
            ->search($this->search)
            ->when(! $this->showingDeleted(), fn (Builder $q) => $this->batch
                ? $q->whereHas('classrooms', fn ($c) => $c->where('batch_id', $this->batch))
                : $q->withoutAlumni())
            ->when($this->classroom, fn (Builder $q) => $q->whereHas('classrooms', fn ($q) => $q->where('classrooms.id', $this->classroom)))
            ->when($this->status === 'no_class', fn (Builder $q) => $q->whereDoesntHave('classrooms'))
            ->when($this->status === 'no_room', fn (Builder $q) => $q->where('is_active', true)
                ->whereDoesntHave('profile', fn ($p) => $p->where('lives_in_dorm', false))
                ->whereDoesntHave('roomAssignments', fn ($r) => $r->whereNull('check_out_date')))
            ->when($this->status === 'non_resident', fn (Builder $q) => $q->whereHas('profile', fn ($p) => $p->where('lives_in_dorm', false)))
            ->when($this->status === 'no_gender', fn (Builder $q) => $q->whereDoesntHave('profile', fn ($p) => $p->whereNotNull('gender')))
            ->when($this->status === 'no_face', fn (Builder $q) => $q->whereDoesntHave('profile', fn ($q) => $q->whereNotNull('face_enrolled_at')))
            ->when($this->status === 'first_login', fn (Builder $q) => $q->where('must_change_password', true))
            ->when($this->status === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->when($this->showingDeleted(), fn (Builder $q) => $q->onlyTrashed());
    }

    // ---- Aksi massal (makro) ----

    public function selectAllFiltered(): void
    {
        abort_unless($this->canBulk(), 403);
        $this->selected = $this->filteredQuery()->pluck('users.id')->all();
    }

    public function clearSelection(): void
    {
        $this->reset('selected');
    }

    protected function canBulk(): bool
    {
        return auth()->user()->can('participant.manage') || auth()->user()->can('dormitory.manage');
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    protected function selectedParticipants(): \Illuminate\Support\Collection
    {
        return User::query()->participants()->with(['profile', 'currentRoomAssignment.room'])->whereIn('id', $this->selected)->orderBy('name')->get();
    }

    public function openBulkClass(): void
    {
        abort_unless(auth()->user()->can('participant.manage'), 403);
        $this->resetErrorBag();
        $this->bulkClassMode = 'single';
        $this->bulkClassroom = $this->classroom;
        $this->bulkClassrooms = [];
        $this->showBulkClass = true;
    }

    public function applyBulkClass(AssignParticipants $assign, DistributeParticipants $distribute): void
    {
        abort_unless(auth()->user()->can('participant.manage'), 403);
        $data = $this->validateBulk(BulkClassroomRequest::rulesFor(), BulkClassroomRequest::messagesFor(), [
            'user_ids' => $this->selected, 'mode' => $this->bulkClassMode,
            'classroom_id' => $this->bulkClassroom, 'classroom_ids' => $this->bulkClassrooms,
        ]);

        if ($data['mode'] === 'single') {
            $classroom = Classroom::query()->findOrFail($data['classroom_id']);
            $count = $assign->handle($classroom, $data['user_ids'], auth()->user());
            $message = __(':count peserta ditempatkan di :classroom.', ['count' => $count, 'classroom' => $classroom->label()]);
        } else {
            $plan = $distribute->plan($this->selectedParticipants(), Classroom::query()->whereIn('id', $data['classroom_ids'])->get());
            $count = $distribute->apply($plan, auth()->user());
            $message = __(':count peserta dibagi rata ke :count_2 kelas.', ['count' => $count, 'count_2' => count($data['classroom_ids'])]);
        }

        $this->showBulkClass = false;
        $this->reset('selected');
        Flux::toast(variant: 'success', text: $message);
    }

    public function openBulkDorm(): void
    {
        abort_unless(auth()->user()->can('dormitory.manage'), 403);
        $this->resetErrorBag();
        $this->bulkDormMode = 'auto';
        $this->bulkRoom = null;
        $this->bulkGender = '';
        $this->showBulkDorm = true;
    }

    public function applyBulkDorm(AssignRooms $rooms, SetDormResidency $residency, SetParticipantGender $setGender): void
    {
        abort_unless(auth()->user()->can('dormitory.manage'), 403);
        $data = $this->validateBulk(BulkDormRequest::rulesFor(), BulkDormRequest::messagesFor(), [
            'user_ids' => $this->selected, 'mode' => $this->bulkDormMode, 'room_id' => $this->bulkRoom, 'gender' => $this->bulkGender ?: null,
        ]);
        $actor = auth()->user();

        // Jenis kelamin adalah data profil peserta: butuh izin kelola peserta juga.
        abort_if($data['mode'] === 'gender' && ! $actor->can('participant.manage'), 403);

        $message = match ($data['mode']) {
            'auto' => (function () use ($rooms, $actor) {
                $plan = $rooms->plan($this->selectedParticipants());
                $placed = $rooms->apply($plan['placements'], $actor);

                return __(':placed peserta ditempatkan di kamar:value', ['placed' => $placed, 'value' => (count($plan['skipped']) ? __(', :count dilewati.', ['count' => count($plan['skipped'])]) : '.')]);
            })(),
            'room' => (function () use ($rooms, $actor, $data) {
                $room = DormRoom::query()->with('dormitory')->findOrFail($data['room_id']);
                $placed = 0;
                $failed = [];
                foreach ($this->selectedParticipants() as $participant) {
                    try {
                        $rooms->assign($room, $participant, $actor);
                        $placed++;
                    } catch (InvalidArgumentException $e) {
                        $failed[] = $e->getMessage();
                    }
                }

                return __(':placed peserta dipindahkan ke kamar :number.:value', ['placed' => $placed, 'number' => $room->number, 'value' => ($failed ? __(' Gagal: :value', ['value' => implode(' ', array_unique($failed))]) : '')]);
            })(),
            'resident' => __(':residency peserta ditandai tinggal di asrama.', ['residency' => $residency->handle($data['user_ids'], true, $actor)]),
            'non_resident' => __(':residency peserta ditandai tidak tinggal di asrama.', ['residency' => $residency->handle($data['user_ids'], false, $actor)]),
            'gender' => __(':set_gender peserta diisi jenis kelaminnya (:label).', ['set_gender' => $setGender->handle($data['user_ids'], Gender::from($data['gender']), $actor), 'label' => Gender::from($data['gender'])->label()]),
        };

        $this->showBulkDorm = false;
        $this->reset('selected');
        Flux::toast(variant: 'success', text: $message);
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $messages
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $attributes
     * @return array<string, mixed>
     */
    protected function validateBulk(array $rules, array $messages, array $input, array $attributes = []): array
    {
        $this->resetErrorBag();
        $validator = Validator::make($input, $rules, $messages, $attributes);

        if ($validator->fails()) {
            throw \Illuminate\Validation\ValidationException::withMessages(collect($validator->errors()->messages())
                ->mapWithKeys(fn ($m, $k) => [str_starts_with($k, 'user_ids') ? 'selected' : $k => $m])->all());
        }

        return $validator->validated();
    }

    /** Pratinjau aksi massal yang sedang dibuka. @return array<string, mixed> */
    protected function bulkPreview(\Illuminate\Support\Collection $classrooms): array
    {
        if ($this->showBulkClass && $this->bulkClassMode === 'distribute' && $this->bulkClassrooms !== []) {
            $participants = $this->selectedParticipants();
            $targets = $classrooms->whereIn('id', array_map('intval', $this->bulkClassrooms))->values();
            $distribute = app(DistributeParticipants::class);

            return ['classSummary' => $distribute->summary($distribute->plan($participants, $targets), $participants)];
        }

        if ($this->showBulkDorm && $this->bulkDormMode === 'auto') {
            $participants = $this->selectedParticipants();
            $plan = app(AssignRooms::class)->plan($participants);
            $rooms = DormRoom::query()->with('dormitory')->whereIn('id', array_unique($plan['placements']))->get()->keyBy('id');

            return ['dormPlan' => [
                'rooms' => collect($plan['placements'])->groupBy(fn ($roomId) => $roomId, preserveKeys: true)
                    ->map(fn ($users, $roomId) => [
                        'label' => __(':name · Kamar :number', ['name' => $rooms[$roomId]->dormitory->name, 'number' => $rooms[$roomId]->number]),
                        'names' => $participants->whereIn('id', $users->keys())->pluck('name')->all(),
                    ])->values()->all(),
                'skipped' => collect($plan['skipped'])->map(fn ($reason, $userId) => [
                    'name' => $participants->firstWhere('id', $userId)?->name, 'reason' => $reason,
                ])->values()->all(),
            ]];
        }

        return [];
    }

    public function with(): array
    {
        $batch = Batch::current();
        $classrooms = Classroom::query()->with('language')->withCount('participants')->when($batch, fn ($q) => $q->where('batch_id', $batch->id))->orderBy('name')->get();
        // Arsip hanya mengubah daftar yang ditampilkan; penempatan kelas selalu ke angkatan aktif.
        $shown = $this->batch ?? $batch?->id;

        return [
            'archive' => new BatchArchive(auth()->user(), $this->batch),
            'filterClassrooms' => $this->batch ? Classroom::query()->where('batch_id', $this->batch)->orderBy('name')->get() : $classrooms,
            'participants' => $this->filteredQuery()
                ->with(['profile', 'currentRoomAssignment.room', 'classrooms' => fn ($q) => $q->when($shown, fn ($q) => $q->where('batch_id', $shown))])
                ->orderBy('name')
                ->paginate(25),
            'classrooms' => $classrooms,
            'genders' => Gender::cases(),
            'relationships' => GuardianRelationship::cases(),
            'canManage' => auth()->user()->can('participant.manage'),
            'canDorm' => auth()->user()->can('dormitory.manage'),
            'canBulk' => $this->canBulk(),
            'showingDeleted' => $this->showingDeleted(),
            'dormRooms' => $this->showBulkDorm && $this->bulkDormMode === 'room'
                ? DormRoom::query()->with('dormitory')->withCount('activeAssignments')->get()
                    ->sortBy(fn ($room) => [$room->dormitory?->name, strlen($room->number), $room->number])->values()
                : collect(),
            'classSummary' => [],
            'dormPlan' => null,
            'passwordTargetName' => $this->showPassword && count($this->passwordTargets) === 1
                ? User::query()->find($this->passwordTargets[0])?->name
                : null,
            ...$this->bulkPreview($classrooms),
        ];
    }
}; ?>

<div>
    <x-page-header :title="__('Peserta')" :subtitle="__('Data peserta, kelas, akun login, dan status pendaftaran wajah.')">
        @if ($canManage)
            <x-slot:actions>
                <flux:button icon="arrow-up-tray" wire:click="openImport">{{ __('Import') }}</flux:button>
                <flux:button variant="primary" icon="plus" wire:click="create">{{ __('Peserta baru') }}</flux:button>
            </x-slot:actions>
        @endif
    </x-page-header>

    {{-- Profil dan akun peserta lama tetap bisa diperbaiki, jadi tanpa keterangan "hanya dibaca". --}}
    <x-batch-filter :archive="$archive" :notice="false" />

    <div class="mb-4 grid gap-2 sm:grid-cols-3">
        <flux:input wire:model.live.debounce.400ms="search" icon="magnifying-glass" :placeholder="__('Nama, NIS, atau email…')" />
        <flux:select wire:model.live="classroom">
            <flux:select.option value="">{{ __('Semua kelas') }}</flux:select.option>
            @foreach ($filterClassrooms as $c)
                <flux:select.option :value="$c->id">{{ $c->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="status">
            <flux:select.option value="">{{ __('Semua status') }}</flux:select.option>
            <flux:select.option value="no_class">{{ __('Belum punya kelas') }}</flux:select.option>
            <flux:select.option value="no_room">{{ __('Asrama: belum dapat kamar') }}</flux:select.option>
            <flux:select.option value="non_resident">{{ __('Tidak tinggal di asrama') }}</flux:select.option>
            <flux:select.option value="no_gender">{{ __('Jenis kelamin belum diisi') }}</flux:select.option>
            <flux:select.option value="no_face">{{ __('Wajah belum didaftarkan') }}</flux:select.option>
            <flux:select.option value="first_login">{{ __('Belum ganti kata sandi awal') }}</flux:select.option>
            <flux:select.option value="inactive">{{ __('Nonaktif') }}</flux:select.option>
            @if ($canManage)
                <flux:select.option value="deleted">{{ __('Terhapus (bisa dipulihkan)') }}</flux:select.option>
            @endif
        </flux:select>
    </div>

    @if ($showingDeleted)
        <flux:callout icon="trash" class="mb-3" data-test="deleted-note"
                      :text="__('Peserta terhapus tidak bisa login dan tidak muncul di daftar, laporan, absen, maupun nilai. Riwayatnya tetap tersimpan; Pulihkan untuk mengaktifkan kembali dengan NIS/email semula.')" />
    @endif

    @if ($participants->isEmpty())
        @if ($showingDeleted)
            <x-empty-state icon="trash" :title="__('Tidak ada peserta terhapus')" />
        @else
            <x-empty-state icon="user-group" :title="__('Belum ada peserta')" :description="__('Tambahkan peserta satu per satu atau import dari Excel/CSV.')" />
        @endif
    @else
        @if ($canBulk)
            <div class="mb-2 flex flex-wrap items-center gap-2 text-sm">
                <flux:button size="sm" icon="check-circle" wire:click="selectAllFiltered">{{ __('Pilih semua hasil (:total)', ['total' => $participants->total()]) }}</flux:button>
                <span class="text-hutan/60 dark:text-santan/60">{{ $showingDeleted ? __('lalu pulihkan sekaligus.') : ($canManage ? __('lalu atur kelas, asrama, atau hapus sekaligus.') : __('lalu atur asrama sekaligus.')) }}</span>
            </div>
        @endif
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        @if ($canBulk)<th class="w-8"><span class="sr-only">{{ __('Pilih') }}</span></th>@endif
                        <th>{{ __('Nama') }}</th><th>{{ __('No. HP') }}</th><th>{{ __('Asal') }}</th><th>{{ __('Kelas') }}</th><th>{{ __('Asrama') }}</th><th>{{ __('Status') }}</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($participants as $participant)
                        <tr wire:key="pt-{{ $participant->id }}">
                            @if ($canBulk)
                                <td>
                                    <input type="checkbox" wire:model.live="selected" value="{{ $participant->id }}" aria-label="{{ __('Pilih :name', ['name' => $participant->name]) }}"
                                           class="size-5 rounded border-woka-200 accent-woka">
                                </td>
                            @endif
                            <td>
                                @if ($participant->trashed())
                                    <span class="font-semibold">{{ $participant->name }}</span>
                                @else
                                    <a href="{{ route('master.participants.show', $participant) }}" wire:navigate class="font-semibold hover:text-woka">{{ $participant->name }}</a>
                                @endif
                                @if ($participant->identity('username'))
                                    <span class="block text-xs text-hutan/60 dark:text-santan/60">{{ $participant->identity('username') }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">{{ Phone::display($participant->identity('phone')) }}</td>
                            <td class="max-w-48 truncate">{{ $participant->profile?->school_name ?? '–' }}</td>
                            <td>{{ $participant->classrooms->first()?->name ?? '–' }}</td>
                            <td class="whitespace-nowrap">
                                @if ($participant->trashed())
                                    –
                                @elseif ($participant->profile?->lives_in_dorm === false)
                                    <flux:badge size="sm" color="zinc">{{ __('Tidak asrama') }}</flux:badge>
                                @elseif ($participant->currentRoomAssignment?->room)
                                    {{ __('Kamar :number', ['number' => $participant->currentRoomAssignment->room->number]) }}
                                @else
                                    <span class="text-xs text-amber-700 dark:text-amber-400">{{ __('Belum dapat kamar') }}</span>
                                @endif
                            </td>
                            <td class="space-x-1 whitespace-nowrap">
                                @if ($participant->trashed())
                                    <flux:badge size="sm" color="red" icon="trash">{{ __('Terhapus :date', ['date' => tanggal($participant->deleted_at, 'j M')]) }}</flux:badge>
                                @endif
                                @unless ($participant->is_active)
                                    <flux:badge size="sm" color="zinc">{{ __('Nonaktif') }}</flux:badge>
                                @endunless
                                @if ($participant->must_change_password)
                                    <flux:badge size="sm" color="amber">{{ __('Sandi awal') }}</flux:badge>
                                @endif
                                @if ($participant->profile?->face_enrolled_at)
                                    <flux:badge size="sm" color="green" icon="face-smile">{{ __('Wajah') }}</flux:badge>
                                @else
                                    <flux:badge size="sm" color="red">{{ __('Wajah belum') }}</flux:badge>
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-end">
                                @if ($canManage && $participant->trashed())
                                    <flux:button size="sm" icon="arrow-uturn-left" wire:click="restore({{ $participant->id }})" data-test="restore-{{ $participant->id }}">{{ __('Pulihkan') }}</flux:button>
                                @elseif ($canManage)
                                    <flux:dropdown align="end">
                                        <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" :aria-label="__('Aksi')" />
                                        <flux:menu>
                                            <flux:menu.item icon="pencil-square" wire:click="edit({{ $participant->id }})">{{ __('Ubah') }}</flux:menu.item>
                                            <flux:menu.item icon="key" wire:click="openPassword({{ $participant->id }})" data-test="password-{{ $participant->id }}">{{ __('Atur kata sandi') }}</flux:menu.item>
                                            <flux:menu.separator />
                                            <flux:menu.item icon="trash" variant="danger" wire:click="delete({{ $participant->id }})" wire:confirm="{{ __('Hapus peserta :name? Akun tidak bisa login dan keluar dari kamar asrama. Riwayat tetap tersimpan dan bisa dipulihkan dari filter Terhapus.', ['name' => $participant->name]) }}">{{ __('Hapus') }}</flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $participants->links() }}</div>
    @endif

    {{-- Bilah aksi massal --}}
    @if ($canBulk && count($selected) > 0)
        {{-- Di atas bottom nav bila peran memakainya; selain itu menempel di bawah layar. --}}
        <div @class([
                'fixed inset-x-3 z-30 mx-auto flex max-w-xl items-center gap-2 rounded-2xl bg-hutan p-3 text-santan shadow-lg lg:bottom-6',
                'bottom-20' => auth()->user()->primaryRole()?->usesBottomNav(),
                'bottom-4' => ! auth()->user()->primaryRole()?->usesBottomNav(),
            ]) data-test="bulk-bar">
            <span class="me-auto text-sm font-semibold">{{ count($selected) }} <span class="hidden sm:inline">{{ __('peserta') }}</span> {{ __('dipilih') }}</span>
            @if ($showingDeleted)
                <flux:button size="sm" icon="arrow-uturn-left" wire:click="restoreSelected" data-test="restore-selected">{{ __('Pulihkan') }}</flux:button>
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearSelection" :aria-label="__('Batal pilih')" class="text-santan!" />
            @else
                @if ($canManage)
                    <flux:button size="sm" icon="academic-cap" wire:click="openBulkClass"><span class="sm:hidden">{{ __('Kelas') }}</span><span class="hidden sm:inline">{{ __('Atur kelas') }}</span></flux:button>
                @endif
                @if ($canDorm)
                    <flux:button size="sm" icon="home-modern" wire:click="openBulkDorm"><span class="sm:hidden">{{ __('Asrama') }}</span><span class="hidden sm:inline">{{ __('Atur asrama') }}</span></flux:button>
                @endif
                <flux:dropdown position="top" align="end">
                    <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" :aria-label="__('Aksi lain')" class="text-santan!" />
                    <flux:menu>
                        @if ($canManage)
                            <flux:menu.item icon="key" wire:click="openPassword" data-test="password-selected">{{ __('Atur kata sandi') }}</flux:menu.item>
                            <flux:menu.item icon="trash" variant="danger" wire:click="deleteSelected" data-test="delete-selected"
                                            wire:confirm="{{ __('Hapus :count peserta terpilih? Akun mereka tidak bisa login, hilang dari daftar dan laporan, dan keluar dari kamar asrama. Riwayat tetap tersimpan dan bisa dipulihkan dari filter Terhapus.', ['count' => count($selected)]) }}">{{ __('Hapus peserta') }}</flux:menu.item>
                        @endif
                        <flux:menu.item icon="x-mark" wire:click="clearSelection">{{ __('Batal pilih') }}</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            @endif
        </div>
        <div class="h-24 lg:h-16"></div>
    @endif

    @if ($canManage)
        <flux:modal wire:model.self="showBulkClass" class="w-full max-w-lg">
            <form wire:submit="applyBulkClass" class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('Atur kelas :count peserta', ['count' => count($selected)]) }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Peserta yang sudah di kelas lain pada angkatan ini akan dipindahkan.') }}</flux:text>
                </div>
                <flux:error name="selected" />

                <flux:radio.group wire:model.live="bulkClassMode" variant="segmented">
                    <flux:radio value="single" :label="__('Satu kelas')" class="data-checked:bg-woka! data-checked:text-white!" />
                    <flux:radio value="distribute" :label="__('Bagi rata')" class="data-checked:bg-woka! data-checked:text-white!" />
                </flux:radio.group>

                @if ($bulkClassMode === 'single')
                    <flux:select wire:model="bulkClassroom" :label="__('Kelas tujuan')">
                        <flux:select.option value="">{{ __('– Pilih kelas –') }}</flux:select.option>
                        @foreach ($classrooms as $c)
                            <flux:select.option :value="$c->id">{{ __(':label (:participants_count peserta)', ['label' => $c->label(), 'participants_count' => $c->participants_count]) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="classroom_id" />
                @else
                    <flux:checkbox.group wire:model.live="bulkClassrooms" :label="__('Bagi ke kelas')" :description="__('Kelas dengan peserta paling sedikit diisi lebih dulu; jenis kelamin diseimbangkan.')">
                        @foreach ($classrooms as $c)
                            <flux:checkbox :value="$c->id" :label="__(':c · :participants_count peserta', ['c' => $c->label(), 'participants_count' => $c->participants_count])" />
                        @endforeach
                    </flux:checkbox.group>
                    <flux:error name="classroom_ids" />

                    @if ($classSummary)
                        <div class="rounded-xl bg-santan p-3 text-sm dark:bg-hutan-800" data-test="class-preview">
                            <p class="mb-2 font-semibold">{{ __('Pratinjau') }}</p>
                            <ul class="space-y-1">
                                @foreach ($classrooms->whereIn('id', array_keys($classSummary)) as $c)
                                    @php($row = $classSummary[$c->id])
                                    <li class="flex justify-between gap-2">
                                        <span class="min-w-0 truncate">{{ $c->label() }}</span>
                                        <span class="shrink-0 font-semibold">+{{ $row['added'] }} <span class="font-normal text-hutan/60 dark:text-santan/60">(L {{ $row['male'] }} · P {{ $row['female'] }})</span></span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal wire:model.self="showPassword" class="w-full max-w-lg">
            <form wire:submit="applyPassword" class="space-y-4" data-test="password-form">
                <div>
                    <flux:heading size="lg">{{ __('Atur kata sandi :value', ['value' => $passwordTargetName ?? jumlah(':count peserta', count($passwordTargets), ['count' => count($passwordTargets)])]) }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Sampaikan kata sandi kepada peserta secara langsung atau lewat pesan pribadi.') }}</flux:text>
                </div>
                <flux:error name="selected" />

                <flux:radio.group wire:model.live="passwordMode" :label="__('Kata sandi')">
                    <flux:radio value="default" :label="__('Kembalikan ke sandi awal')" :description="__('Sandi awal program; peserta wajib menggantinya saat login berikutnya.')" />
                    <flux:radio value="custom" :label="__('Atur kata sandi baru')" :description="__('Isi sendiri kata sandi untuk peserta.')" />
                </flux:radio.group>

                @if ($passwordMode === 'custom')
                    <div class="space-y-3 rounded-xl bg-santan p-3 dark:bg-hutan-800">
                        <flux:input wire:model="newPassword" :label="__('Kata sandi baru')" type="password" viewable autocomplete="new-password"
                                    :description="__('Minimal 8 karakter, berisi huruf dan angka.')" data-test="new-password" />
                        <flux:error name="password" />
                        <flux:checkbox wire:model="passwordMustChange" :label="__('Wajib diganti saat login berikutnya')"
                                       :description="__('Matikan bila peserta boleh terus memakai kata sandi ini.')" />
                    </div>
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    @if ($canDorm)
        <flux:modal wire:model.self="showBulkDorm" class="w-full max-w-lg">
            <form wire:submit="applyBulkDorm" class="space-y-4">
                <flux:heading size="lg">{{ __('Atur asrama :count peserta', ['count' => count($selected)]) }}</flux:heading>
                <flux:error name="selected" />

                <flux:radio.group wire:model.live="bulkDormMode" :label="__('Tindakan')">
                    <flux:radio value="auto" :label="__('Isi kamar otomatis')" :description="__('Ditempatkan di kamar kosong sesuai jenis kelamin dan sisa kapasitas.')" />
                    <flux:radio value="room" :label="__('Pindahkan ke kamar tertentu')" />
                    <flux:radio value="non_resident" :label="__('Tandai tidak tinggal di asrama')" :description="__('Dikeluarkan dari kamar; tidak ikut absen malam, izin keluar, dan keluhan asrama.')" />
                    <flux:radio value="resident" :label="__('Tandai tinggal di asrama')" />
                    @if ($canManage)
                        <flux:radio value="gender" :label="__('Isi jenis kelamin')" :description="__('Wajib sebelum isi kamar otomatis (asrama putra/putri).')" />
                    @endif
                </flux:radio.group>

                @if ($bulkDormMode === 'gender')
                    <flux:radio.group wire:model="bulkGender" variant="segmented">
                        @foreach ($genders as $gender)
                            <flux:radio :value="$gender->value" :label="$gender->label()" class="data-checked:bg-woka! data-checked:text-white!" />
                        @endforeach
                    </flux:radio.group>
                    <flux:error name="gender" />
                @endif

                @if ($bulkDormMode === 'room')
                    <flux:select wire:model="bulkRoom" :label="__('Kamar tujuan')">
                        <flux:select.option value="">{{ __('– Pilih kamar –') }}</flux:select.option>
                        @foreach ($dormRooms as $room)
                            <flux:select.option :value="$room->id">{{ __(':name · Kamar :number (:active_assignments_count/:capacity)', ['name' => $room->dormitory?->name, 'number' => $room->number, 'active_assignments_count' => $room->active_assignments_count, 'capacity' => $room->capacity]) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="room_id" />
                @endif

                @if ($bulkDormMode === 'auto' && $dormPlan)
                    <div class="max-h-64 space-y-2 overflow-y-auto rounded-xl bg-santan p-3 text-sm dark:bg-hutan-800" data-test="dorm-preview">
                        <p class="font-semibold">{{ __('Pratinjau: :value ditempatkan, :count dilewati', ['value' => collect($dormPlan['rooms'])->sum(fn ($r) => count($r['names'])), 'count' => count($dormPlan['skipped'])]) }}</p>
                        @foreach ($dormPlan['rooms'] as $row)
                            <p><span class="font-semibold">{{ $row['label'] }}:</span> {{ implode(', ', $row['names']) }}</p>
                        @endforeach
                        @foreach ($dormPlan['skipped'] as $row)
                            <p class="text-amber-800 dark:text-amber-300">{{ $row['name'] }} — {{ $row['reason'] }}</p>
                        @endforeach
                    </div>
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    @if ($canManage)
    {{-- Form peserta --}}
    <flux:modal wire:model.self="showForm" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Ubah peserta') : __('Peserta baru') }}</flux:heading>
            @unless ($editingId)
                <flux:callout icon="key" color="amber" :text="__('Akun baru memakai kata sandi awal dan wajib diganti saat login pertama.')" />
            @endunless

            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input wire:model="form.name" :label="__('Nama lengkap')" class="sm:col-span-2" required />
                <flux:input wire:model="form.phone" :label="__('No. HP (untuk login)')" type="tel" placeholder="08xxxxxxxxxx" />
                <flux:input wire:model="form.username" :label="__('NIS (opsional)')" />
                <flux:input wire:model="form.email" :label="__('Email (opsional)')" type="email" />
                <flux:select wire:model="form.classroom_id" :label="__('Kelas')">
                    <flux:select.option value="">{{ __('– Belum ada kelas –') }}</flux:select.option>
                    @foreach ($classrooms as $c)
                        <flux:select.option :value="$c->id">{{ $c->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.school_name" :label="__('Asal sekolah/kampus')" />
                <flux:input wire:model="form.major" :label="__('Jurusan')" />
                <flux:select wire:model="form.gender" :label="__('Jenis kelamin')">
                    <flux:select.option value="">–</flux:select.option>
                    @foreach ($genders as $gender)
                        <flux:select.option :value="$gender->value">{{ $gender->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.birth_date" :label="__('Tanggal lahir')" type="date" />
                <flux:input wire:model="form.emergency_contact_name" :label="__('Kontak darurat')" />
                <flux:input wire:model="form.emergency_contact_phone" :label="__('HP kontak darurat')" type="tel" />
                <flux:input wire:model="form.guardian_name" :label="__('Nama orang tua/wali')" />
                <flux:select wire:model="form.guardian_relationship" :label="__('Hubungan dengan peserta')">
                    <flux:select.option value="">–</flux:select.option>
                    @foreach ($relationships as $relationship)
                        <flux:select.option :value="$relationship->value">{{ $relationship->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.guardian_phone" :label="__('HP orang tua/wali')" type="tel" placeholder="081234567890"
                            :description="__('Boleh kosong; peserta wajib mengisinya saat login.')" />
                <flux:switch wire:model="form.lives_in_dorm" :label="__('Tinggal di asrama')" class="sm:col-span-2"
                             :description="__('Matikan untuk peserta pulang-pergi: dikeluarkan dari kamar dan konsumsinya mengikuti pengaturan tim konsumsi.')" />
                <flux:input wire:model="form.target_exam" :label="__('Target ujian')" :placeholder="__('IELTS, HSK 3, JFT')" />
                <flux:input wire:model="form.target_score" :label="__('Target skor')" />
                <flux:textarea wire:model="form.allergies" :label="__('Alergi / pantangan makanan')" rows="2" class="sm:col-span-2" />
                <flux:textarea wire:model="form.medical_history" :label="__('Riwayat penyakit (rahasia)')" rows="2" class="sm:col-span-2" />
            </div>
            <flux:switch wire:model="form.is_active" :label="__('Akun aktif')" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Import --}}
    <flux:modal wire:model.self="showImport" class="w-full max-w-lg">
        <div class="space-y-4">
            <flux:heading size="lg">{{ __('Import peserta') }}</flux:heading>
            <flux:text>
                {{ __('Unggah Excel/CSV dengan kolom minimal') }} <strong>nama</strong> {{ __('dan') }} <strong>no_hp</strong>{{ __('. Kolom lain opsional: nis, email, asal_sekolah, jurusan, jenis_kelamin (L/P), tanggal_lahir, kelas, alergi, riwayat_penyakit, kontak_darurat_nama, kontak_darurat_hp. Peserta yang sudah ada (No. HP/NIS/email sama) akan diperbarui.') }}
            </flux:text>
            <flux:button size="sm" icon="arrow-down-tray" :href="route('master.participants.template')">{{ __('Unduh template') }}</flux:button>

            <form wire:submit="import" class="space-y-4">
                <flux:input type="file" wire:model="importFile" :label="__('Berkas Excel/CSV')" accept=".xlsx,.xls,.csv" />
                <flux:select wire:model="importClassroom" :label="__('Masukkan ke kelas (opsional)')">
                    <flux:select.option value="">{{ __('– Sesuai kolom "kelas" / tanpa kelas –') }}</flux:select.option>
                    @foreach ($classrooms as $c)
                        <flux:select.option :value="$c->id">{{ $c->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Tutup') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" icon="arrow-up-tray">{{ __('Import') }}</flux:button>
                </div>
            </form>

            @if ($importResult)
                <flux:callout icon="check-circle" color="green" :heading="$importResult['summary']" />
                @if ($importResult['warnings'])
                    <flux:callout icon="exclamation-triangle" color="amber" :heading="__('Perlu diperiksa')">
                        <flux:callout.text>
                            <ul class="list-disc ps-4">
                                @foreach ($importResult['warnings'] as $warning)
                                    <li>{{ $warning }}</li>
                                @endforeach
                            </ul>
                        </flux:callout.text>
                    </flux:callout>
                @endif
                @if ($importResult['notes'])
                    <flux:callout icon="information-circle" :heading="__('Catatan dari berkas')">
                        <flux:callout.text>
                            <ul class="list-disc ps-4">
                                @foreach ($importResult['notes'] as $note)
                                    <li>{{ $note }}</li>
                                @endforeach
                            </ul>
                        </flux:callout.text>
                    </flux:callout>
                @endif
            @endif
        </div>
    </flux:modal>
    @endif
</div>
