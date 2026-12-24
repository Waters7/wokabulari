<?php

use App\Actions\Quizzes\ImportQuiz;
use App\Actions\Quizzes\ManageQuiz;
use App\Enums\LanguageAspect;
use App\Enums\QuizStatus;
use App\Enums\QuizType;
use App\Enums\ReadingDisplay;
use App\Enums\ResultVisibility;
use App\Http\Requests\QuizRequest;
use App\Models\Classroom;
use App\Models\LearningSession;
use App\Models\Quiz;
use App\Support\BatchArchive;
use App\Support\Week;
use Flux\Flux;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('Quiz & ujian')] class extends Component {
    use WithFileUploads;
    use WithPagination;

    #[Url]
    public ?int $classroom = null;

    /** Arsip yang dibuka; null = angkatan aktif */
    #[Url(as: 'angkatan')]
    public ?int $batch = null;

    #[Url]
    public string $type = '';

    /** current = terbit & belum tutup, draft = draf, past = sudah lewat */
    #[Url]
    public string $tab = 'current';

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** Bagian "Pengaturan lain" di form quiz (jarang diubah). */
    public bool $showMore = false;

    /** Pengaturan dibuka dari halaman quiz: setelah disimpan kembali ke sana. */
    public bool $backToQuiz = false;

    /** Judul usulan terakhir; judul hanya diganti otomatis selama belum diketik sendiri. */
    public string $titleSuggestion = '';

    /** Kolom yang dilipat di "Pengaturan lain". */
    public const ADVANCED = ['instructions', 'aspect', 'max_attempts', 'passing_score', 'score_scale', 'result_visibility', 'reading_display', 'shuffle_questions', 'shuffle_options'];

    public bool $showImport = false;

    /** @var array<string, mixed> */
    public array $importForm = [];

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $importFile = null;

    /** @var list<string> */
    public array $importErrors = [];

    public function mount(): void
    {
        $opened = $this->batch;
        $this->batch = BatchArchive::resolve($this->batch, $this->classroom);
        if ($this->batch && ! $opened) {
            $this->tab = 'past';
        }
        $this->resetForm();

        if (! in_array($this->tab, ['current', 'draft', 'past'], true)) {
            $this->tab = 'current';
        }

        $this->openFromLink();
    }

    /**
     * Tautan dari halaman sesi atau quiz langsung membuka form:
     * ?buat=pretest&sesi=ID (quiz baru), ?impor=1&sesi=ID (import Excel), ?ubah=ID (pengaturan quiz).
     */
    protected function openFromLink(): void
    {
        $user = auth()->user();
        $sessionId = request()->integer('sesi');
        $session = $sessionId ? LearningSession::query()->forTeacher($user)->find($sessionId) : null;
        if ($session && ! $this->classrooms()->contains('id', $session->classroom_id)) {
            $session = null;
        }

        $editId = request()->integer('ubah');
        $type = QuizType::tryFrom(request()->string('buat')->toString());

        if ($editId && ($quiz = Quiz::find($editId)) && $user->can('update', $quiz)) {
            $this->edit($quiz->id);
            $this->backToQuiz = true;
        } elseif ($type && $user->can('create', Quiz::class)) {
            $this->create();
            $this->form['type'] = $type->value;
            $this->updatedFormType($type->value);
            if ($session) {
                $this->form = array_merge($this->form, ['classroom_id' => $session->classroom_id, 'learning_session_id' => $session->id], $this->scheduleFrom($session, $type));
            }
            $this->suggestTitle();
        } elseif (request()->boolean('impor') && $user->can('create', Quiz::class)) {
            $this->openImport();
            if ($session) {
                $this->importForm = array_merge($this->importForm, ['classroom_id' => $session->classroom_id, 'learning_session_id' => $session->id], $this->scheduleFrom($session, QuizType::Pretest));
            }
        }
    }

    /**
     * Jadwal awal mengikuti sesi yang belum lewat: dibuka saat sesi mulai; pretest/posttest
     * ditutup saat sesi selesai, quiz lain dua hari kemudian. Pengajar tetap bisa mengubahnya.
     *
     * @return array{opens_at?: string, closes_at?: string}
     */
    protected function scheduleFrom(LearningSession $session, QuizType $type): array
    {
        if ($session->endsAt()->isPast()) {
            return [];
        }

        $closes = in_array($type, [QuizType::Pretest, QuizType::Posttest], true)
            ? $session->endsAt()
            : $session->date->copy()->addDays(2)->setTime(22, 0);

        return ['opens_at' => $session->startsAt()->format('Y-m-d\TH:i'), 'closes_at' => $closes->format('Y-m-d\TH:i')];
    }

    /** Usulan judul dari jenis dan topik sesi, mis. "Pretest: Merawat Lansia". */
    protected function suggestTitle(): void
    {
        if ($this->editingId) {
            return;
        }

        $type = QuizType::tryFrom((string) ($this->form['type'] ?? ''));
        $sessionId = filled($this->form['learning_session_id'] ?? null) ? (int) $this->form['learning_session_id'] : null;
        $session = $sessionId ? LearningSession::query()->forTeacher(auth()->user())->find($sessionId) : null;
        $suggestion = $type && $session ? Str::limit($type->label().': '.$session->topic, 250, '') : '';

        if (in_array(trim((string) ($this->form['title'] ?? '')), ['', $this->titleSuggestion], true)) {
            $this->form['title'] = $suggestion;
        }
        $this->titleSuggestion = $suggestion;
    }

    public function updatedFormLearningSessionId(): void
    {
        $this->suggestTitle();
    }

    public function updatedFormClassroomId(): void
    {
        // Sesi milik kelas lain tidak berlaku lagi.
        $this->form['learning_session_id'] = '';
        $this->suggestTitle();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'classroom', 'type'], true)) {
            $this->resetPage();
        }
    }

    /** Quiz arsip semuanya sudah lewat, jadi langsung buka daftar itu. */
    public function updatedBatch(): void
    {
        $this->classroom = null;
        $this->tab = $this->batch ? 'past' : 'current';
        $this->resetPage();
        $this->resetForm();
    }

    protected function classrooms()
    {
        $user = auth()->user();

        return Classroom::query()->inBatch($this->batch)->with('language')
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->taughtBy($user))
            ->orderBy('name')->get();
    }

    protected function resetForm(): void
    {
        $this->form = [
            'classroom_id' => $this->classroom ?? $this->classrooms()->first()?->id,
            'learning_session_id' => '',
            'type' => QuizType::Quiz->value,
            'title' => '',
            'instructions' => '',
            'aspect' => LanguageAspect::Vocabulary->value,
            'opens_at' => now()->addHour()->startOfHour()->format('Y-m-d\TH:i'),
            'closes_at' => now()->addDays(2)->setTime(22, 0)->format('Y-m-d\TH:i'),
            'duration_minutes' => 20,
            'max_attempts' => 1,
            'passing_score' => 70,
            'shuffle_questions' => true,
            'shuffle_options' => true,
            'result_visibility' => ResultVisibility::Immediately->value,
            'reading_display' => ReadingDisplay::Ruby->value,
            'score_scale' => 100,
        ];
    }

    public function updatedFormType(string $value): void
    {
        // Pretest/posttest: hasil tidak langsung tampil, satu kali kesempatan.
        if (in_array($value, ['pretest', 'posttest'], true)) {
            $this->form['result_visibility'] = ResultVisibility::AfterClose->value;
            $this->form['max_attempts'] = 1;
        }
        if ($value === 'tryout') {
            $this->form['score_scale'] = 200;
            $this->form['duration_minutes'] = 40;
            $this->form['reading_display'] = ReadingDisplay::Hidden->value;
        }

        $this->suggestTitle();
    }

    public function create(): void
    {
        $this->authorize('create', Quiz::class);
        $this->resetErrorBag();
        $this->editingId = null;
        $this->resetForm();
        $this->titleSuggestion = '';
        $this->showMore = false;
        $this->backToQuiz = false;
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $quiz = Quiz::findOrFail($id);
        $this->authorize('update', $quiz);
        $this->resetErrorBag();
        $this->editingId = $id;
        $this->form = [
            'classroom_id' => $quiz->classroom_id,
            'learning_session_id' => $quiz->learning_session_id ?? '',
            'type' => $quiz->type->value,
            'title' => $quiz->title,
            'instructions' => $quiz->instructions ?? '',
            'aspect' => $quiz->aspect->value,
            'opens_at' => $quiz->opens_at?->format('Y-m-d\TH:i') ?? '',
            'closes_at' => $quiz->closes_at?->format('Y-m-d\TH:i') ?? '',
            'duration_minutes' => $quiz->duration_minutes,
            'max_attempts' => $quiz->max_attempts,
            'passing_score' => $quiz->passing_score,
            'shuffle_questions' => $quiz->shuffle_questions,
            'shuffle_options' => $quiz->shuffle_options,
            'result_visibility' => $quiz->result_visibility->value,
            'reading_display' => $quiz->reading_display->value,
            'score_scale' => $quiz->score_scale,
        ];
        $this->titleSuggestion = '';
        $this->showMore = false;
        $this->backToQuiz = false;
        $this->showForm = true;
    }

    public function save(ManageQuiz $manage): void
    {
        $this->resetErrorBag();
        $quiz = $this->editingId ? Quiz::findOrFail($this->editingId) : null;
        $this->authorize($quiz ? 'update' : 'create', $quiz ?? Quiz::class);

        $validator = Validator::make($this->form, QuizRequest::rulesFor(), [], ['classroom_id' => __('kelas'), 'title' => __('judul'), 'opens_at' => __('waktu buka'), 'closes_at' => __('waktu tutup'), 'duration_minutes' => __('durasi'), 'max_attempts' => __('jumlah percobaan'), 'passing_score' => __('nilai lulus')]);
        if ($validator->fails()) {
            // Kesalahan di kolom yang dilipat: buka "Pengaturan lain" agar terlihat.
            $this->showMore = $this->showMore || $validator->errors()->hasAny(self::ADVANCED);

            throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn ($m, $k) => ['form.'.$k => $m])->all());
        }

        $classroom = $this->classrooms()->firstWhere('id', $this->form['classroom_id']);
        abort_unless($classroom && ! $classroom->isArchived(), 403);

        try {
            $saved = $manage->save($classroom, auth()->user(), $validator->validated(), $quiz);
        } catch (\InvalidArgumentException $e) {
            $this->addError('form.learning_session_id', $e->getMessage());

            return;
        }

        $this->showForm = false;

        if (! $quiz) {
            $this->redirectRoute('teach.quizzes.show', ['quiz' => $saved, 'tab' => 'soal'], navigate: true);

            return;
        }

        if ($this->backToQuiz) {
            session()->flash('status', __('Pengaturan quiz tersimpan.'));
            $this->redirectRoute('teach.quizzes.show', ['quiz' => $quiz], navigate: true);

            return;
        }

        Flux::toast(variant: 'success', text: __('Pengaturan quiz tersimpan.'));
    }

    public function openImport(): void
    {
        $this->authorize('create', Quiz::class);
        $this->resetErrorBag();
        $this->importErrors = [];
        $this->importFile = null;
        $this->importForm = [
            'classroom_id' => $this->classroom ?? $this->classrooms()->first()?->id,
            'learning_session_id' => '',
            'opens_at' => now()->addHour()->startOfHour()->format('Y-m-d\TH:i'),
            'closes_at' => now()->addDays(2)->setTime(22, 0)->format('Y-m-d\TH:i'),
        ];
        $this->showImport = true;
    }

    public function updatedImportFormClassroomId(): void
    {
        $this->importForm['learning_session_id'] = '';
    }

    /**
     * Buat quiz dari templat Excel. Gagal satu baris = tidak ada yang tersimpan; daftar kesalahan tampil di modal.
     */
    public function importQuiz(ImportQuiz $import): void
    {
        $this->authorize('create', Quiz::class);
        $this->resetErrorBag();
        $this->importErrors = [];

        $validator = Validator::make($this->importForm + ['file' => $this->importFile], QuizRequest::importRules(), [], [
            'classroom_id' => __('kelas'), 'learning_session_id' => __('sesi'), 'opens_at' => __('waktu buka'), 'closes_at' => __('waktu tutup'), 'file' => __('berkas'),
        ]);
        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->messages())
                ->mapWithKeys(fn ($m, $k) => [$k === 'file' ? 'importFile' : 'importForm.'.$k => $m])->all());
        }

        $classroom = $this->classrooms()->firstWhere('id', (int) $this->importForm['classroom_id']);
        abort_unless($classroom && ! $classroom->isArchived(), 403);

        $sessionId = filled($this->importForm['learning_session_id'] ?? null) ? (int) $this->importForm['learning_session_id'] : null;
        if ($sessionId && ! $this->sessionsFor($classroom->id, $sessionId)->contains('id', $sessionId)) {
            $this->addError('importForm.learning_session_id', __('Sesi tidak ditemukan di kelas ini.'));

            return;
        }

        $result = $import->handle($classroom, auth()->user(), $this->importFile->getRealPath(), [
            'learning_session_id' => $sessionId,
            'opens_at' => $this->importForm['opens_at'] ?: null,
            'closes_at' => $this->importForm['closes_at'] ?: null,
        ]);

        if (! $result['quiz']) {
            $this->importErrors = $result['errors'];

            return;
        }

        $quiz = $result['quiz'];
        $this->showImport = false;
        session()->flash('status', collect([__('":quiz" dibuat dari Excel dengan :count soal (draf). Periksa soal, lalu Terbitkan.', ['quiz' => $quiz->title, 'count' => $quiz->questions()->count()])])->merge($result['warnings'])->implode(' '));
        $this->redirectRoute('teach.quizzes.show', ['quiz' => $quiz, 'tab' => 'soal'], navigate: true);
    }

    /**
     * Sesi kelas yang boleh dipilih pengajar ini (sama dengan pilihan di form quiz).
     *
     * @return \Illuminate\Support\Collection<int, LearningSession>
     */
    protected function sessionsFor(?int $classroomId, ?int $include = null): \Illuminate\Support\Collection
    {
        if (! $classroomId) {
            return collect();
        }

        $query = fn () => LearningSession::query()->forTeacher(auth()->user())->where('classroom_id', $classroomId);
        $sessions = $query()->orderByDesc('date')->limit(40)->get();

        // Sesi yang sudah dipilih (mis. dari tautan halaman sesi) tetap ada di pilihan walau lebih lama.
        if ($include && ! $sessions->contains('id', $include) && ($extra = $query()->find($include))) {
            $sessions->push($extra);
        }

        return $sessions;
    }

    public function delete(int $id, ManageQuiz $manage): void
    {
        $quiz = Quiz::findOrFail($id);
        $this->authorize('update', $quiz);

        try {
            $manage->delete($quiz);
        } catch (\InvalidArgumentException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        $this->showForm = false;
        $this->editingId = null;
        Flux::toast(variant: 'success', text: __('Quiz ":quiz" dihapus. Soal-soalnya tetap ada di bank soal.', ['quiz' => $quiz->title]));
    }

    public function with(): array
    {
        $classrooms = $this->classrooms();

        $base = fn () => Quiz::query()
            ->whereIn('classroom_id', $classrooms->pluck('id'))
            ->when($this->classroom, fn ($q) => $q->where('classroom_id', $this->classroom))
            ->when($this->type, fn ($q) => $q->where('type', $this->type));

        // Berjalan: minggu terdekat di atas. Sudah lewat: yang terakhir di atas.
        // Draf tidak dikelompokkan per minggu; jadwalnya ditentukan pengajar saat menerbitkan.
        // Arsip: semua quiz terbit sudah lewat, termasuk yang tidak punya waktu tutup.
        $scope = fn ($q, string $tab) => match (true) {
            $tab === 'past' => $this->batch ? $q->where('status', '!=', QuizStatus::Draft) : $q->ended(),
            $tab === 'draft' => $q->where('status', QuizStatus::Draft),
            $this->batch !== null => $q->whereRaw('1 = 0'),
            default => $q->notEnded()->where('status', QuizStatus::Published),
        };
        $direction = $this->tab === 'current' ? 'asc' : 'desc';
        $quizzes = $scope($base(), $this->tab)
            ->with('classroom')
            ->withCount(['questions', 'attempts as finished_count' => fn ($q) => $q->where('status', '!=', 'in_progress'), 'attempts as pending_count' => fn ($q) => $q->where('status', 'needs_grading')])
            ->when($this->tab === 'draft', fn ($q) => $q->latest('updated_at'), fn ($q) => $q->orderByRaw('COALESCE(opens_at, created_at) '.$direction))
            ->orderBy('id', $direction)
            ->paginate(15);

        return [
            'quizzes' => $quizzes,
            'weeks' => $this->tab === 'draft'
                ? collect(['' => $quizzes->getCollection()])->filter->isNotEmpty()
                : $quizzes->getCollection()->groupBy(fn (Quiz $quiz) => Week::label($quiz->weekDate())),
            'counts' => collect(['current', 'draft', 'past'])->mapWithKeys(fn (string $tab) => [$tab => $scope($base(), $tab)->count()])->all(),
            'classrooms' => $classrooms,
            'archive' => $archive = new BatchArchive(auth()->user(), $this->batch),
            'readOnly' => $archive->selected !== null,
            'sessions' => $this->sessionsFor(filled($this->form['classroom_id'] ?? null) ? (int) $this->form['classroom_id'] : null, filled($this->form['learning_session_id'] ?? null) ? (int) $this->form['learning_session_id'] : null),
            'importSessions' => $this->showImport ? $this->sessionsFor(filled($this->importForm['classroom_id'] ?? null) ? (int) $this->importForm['classroom_id'] : null, filled($this->importForm['learning_session_id'] ?? null) ? (int) $this->importForm['learning_session_id'] : null) : collect(),
            'types' => QuizType::cases(),
            'aspects' => LanguageAspect::cases(),
            'visibilities' => ResultVisibility::cases(),
            'displays' => ReadingDisplay::cases(),
            'editingAttempts' => $this->editingId ? \App\Models\QuizAttempt::query()->where('quiz_id', $this->editingId)->count() : 0,
        ];
    }
}; ?>

<div>
    <x-page-header :title="__('Quiz & ujian')" :subtitle="__('Quiz, pretest, posttest, dan tryout. Kunci jawaban tidak pernah dikirim ke peserta sebelum dikumpulkan.')">
        <x-slot:actions>
            <flux:button icon="rectangle-stack" :href="route('teach.questions.index')" wire:navigate>{{ __('Bank soal') }}</flux:button>
            @unless ($readOnly)
                <flux:button icon="arrow-up-tray" wire:click="openImport" data-test="quiz-import-open">{{ __('Import Excel') }}</flux:button>
                <flux:button variant="primary" icon="plus" wire:click="create">{{ __('Quiz baru') }}</flux:button>
            @endunless
        </x-slot:actions>
    </x-page-header>

    <x-batch-filter :archive="$archive" />

    @if (session('status'))
        <flux:callout class="mb-4" icon="check-circle" color="green" :text="session('status')" data-test="quiz-status" />
    @endif

    <flux:radio.group wire:model.live="tab" variant="segmented" class="mb-3" :aria-label="__('Tampilkan quiz')" data-test="quiz-tabs">
        <flux:radio value="current" class="px-2!" :label="__('Berjalan (:current)', ['current' => $counts['current']])" />
        <flux:radio value="draft" class="px-2!" :label="__('Draf (:draft)', ['draft' => $counts['draft']])" />
        <flux:radio value="past" class="px-2!" :label="__('Sudah lewat (:past)', ['past' => $counts['past']])" />
    </flux:radio.group>

    <div class="mb-4 grid gap-2 sm:grid-cols-3">
        <flux:select wire:model.live="classroom">
            <flux:select.option value="">{{ __('Semua kelas saya') }}</flux:select.option>
            @foreach ($classrooms as $c)
                <flux:select.option :value="$c->id">{{ $c->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="type">
            <flux:select.option value="">{{ __('Semua jenis') }}</flux:select.option>
            @foreach ($types as $t)
                <flux:select.option :value="$t->value">{{ $t->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @foreach ($weeks as $week => $items)
        @if ($week !== '')
            <h2 @class(['mb-2 text-sm font-bold uppercase tracking-wide text-hutan/60 dark:text-santan/60', 'mt-5' => ! $loop->first]) data-test="quiz-week">{{ $week }}</h2>
        @else
            <p class="mb-2 text-sm text-hutan/60 dark:text-santan/60">{{ __('Draf belum terlihat peserta. Atur jadwalnya, lalu Terbitkan.') }}</p>
        @endif
        <div class="space-y-2">
            @foreach ($items as $quiz)
                {{-- Tombol pengaturan di luar tautan kartu agar tidak ikut membuka halaman quiz. --}}
                <x-card wire:key="qz-{{ $quiz->id }}" class="transition hover:ring-woka-200 hover:shadow-sm">
                    <div class="flex items-start justify-between gap-2">
                        <a href="{{ route('teach.quizzes.show', $quiz) }}" wire:navigate class="min-w-0 flex-1">
                            <p class="text-xs text-hutan/60 dark:text-santan/60">{{ $quiz->classroom->label() }} · {{ $quiz->opens_at ? tanggal_jam($quiz->opens_at) : __('Tanpa jadwal') }}{{ $quiz->closes_at ? ' – '.tanggal_jam($quiz->closes_at) : '' }}</p>
                            <p class="font-display text-lg font-bold">{{ $quiz->title }}</p>
                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                                <x-status-badge :status="$quiz->type" />
                                <x-status-badge :status="$quiz->status" />
                                <span>{{ __(':questions_count soal · :duration_minutes menit · :finished_count mengerjakan', ['questions_count' => $quiz->questions_count, 'duration_minutes' => $quiz->duration_minutes, 'finished_count' => $quiz->finished_count]) }}</span>
                                @if ($quiz->pending_count)<flux:badge size="sm" color="amber">{{ __(':pending_count perlu dinilai', ['pending_count' => $quiz->pending_count]) }}</flux:badge>@endif
                            </div>
                        </a>
                        @unless ($readOnly)
                            <flux:button size="sm" variant="ghost" icon="cog-6-tooth" wire:click="edit({{ $quiz->id }})" :aria-label="__('Pengaturan')" class="shrink-0" />
                        @endunless
                    </div>
                </x-card>
            @endforeach
        </div>
    @endforeach

    @if ($quizzes->isEmpty())
        @if ($tab === 'past')
            <x-empty-state icon="pencil-square" :title="__('Belum ada quiz yang lewat')" :description="__('Quiz yang sudah ditutup akan pindah ke sini.')" />
        @elseif ($tab === 'draft')
            <x-empty-state icon="pencil-square" :title="__('Tidak ada draf')" :description="__('Quiz baru dan hasil import Excel tersimpan sebagai draf sampai diterbitkan.')" />
        @else
            <x-empty-state icon="pencil-square" :title="__('Tidak ada quiz berjalan')" :description="match (true) { $counts['draft'] > 0 => __('Ada :draft draf yang belum terbit di tombol Draf.', ['draft' => $counts['draft']]), $counts['past'] > 0 => __('Quiz yang sudah ditutup ada di tombol Sudah lewat.'), default => __('Buat quiz baru atau import dari Excel.') }" />
        @endif
    @endif
    <div class="mt-4">{{ $quizzes->links() }}</div>

    <flux:modal wire:model.self="showForm" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Pengaturan quiz') : __('Quiz baru') }}</flux:heading>
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:select wire:model.live="form.classroom_id" :label="__('Kelas')" :disabled="$editingAttempts > 0">
                    @foreach ($classrooms as $c)
                        <flux:select.option :value="$c->id">{{ $c->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="form.type" :label="__('Jenis')">
                    @foreach ($types as $t)
                        <flux:select.option :value="$t->value">{{ $t->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:select wire:model.live="form.learning_session_id" :label="__('Sesi')" :description="$editingAttempts > 0 ? __('Nilai peserta ikut pindah bila sesi diganti.') : null">
                <flux:select.option value="">{{ __('– Tidak ditautkan –') }}</flux:select.option>
                @foreach ($sessions as $s)
                    <flux:select.option :value="$s->id">{{ tanggal($s->date, 'j M') }} · {{ \Illuminate\Support\Str::limit($s->topic, 40) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="form.title" :label="__('Judul')"
                        :description="$titleSuggestion !== '' && $form['title'] === $titleSuggestion ? __('Diisi dari jenis dan topik sesi. Boleh diubah.') : null" />
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input wire:model="form.opens_at" type="datetime-local" :label="__('Dibuka')" />
                <flux:input wire:model="form.closes_at" type="datetime-local" :label="__('Ditutup')" />
                <flux:input wire:model="form.duration_minutes" type="number" min="1" :label="__('Durasi (menit)')" />
            </div>

            @php
                $visibilityLabel = ResultVisibility::tryFrom((string) $form['result_visibility'])?->label();
                $moreSummary = collect([
                    __(':count× percobaan', ['count' => (int) $form['max_attempts']]),
                    __('lulus :score%', ['score' => (int) $form['passing_score']]),
                    $visibilityLabel ? __('hasil: :visibility', ['visibility' => Str::lower($visibilityLabel)]) : null,
                    $form['shuffle_questions'] ? __('soal diacak') : __('soal berurutan'),
                ])->filter()->implode(' · ');
            @endphp
            {{-- Buka-tutup langsung di browser; server tetap bisa membukanya bila ada kesalahan di dalamnya. --}}
            <div class="rounded-xl ring-1 ring-woka-100 dark:ring-hutan-800" data-test="quiz-more" x-data="{ more: $wire.entangle('showMore') }">
                <button type="button" x-on:click="more = ! more" x-bind:aria-expanded="more ? 'true' : 'false'" aria-controls="quiz-more-panel"
                        class="flex min-h-11 w-full items-center justify-between gap-3 px-3 py-2 text-start">
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold">{{ __('Pengaturan lain') }}</span>
                        <span class="block text-xs text-hutan/60 dark:text-santan/60">{{ $moreSummary }}</span>
                    </span>
                    <flux:icon.chevron-down variant="micro" class="shrink-0 transition" x-bind:class="more && 'rotate-180'" />
                </button>
                <div id="quiz-more-panel" x-show="more"{{ $showMore ? '' : ' x-cloak' }} class="space-y-3 border-t border-woka-100 p-3 dark:border-hutan-800">
                        <flux:textarea wire:model="form.instructions" :label="__('Petunjuk')" rows="2" />
                        <div class="grid gap-3 sm:grid-cols-2">
                            <flux:select wire:model="form.aspect" :label="__('Aspek')">
                                @foreach ($aspects as $a)
                                    <flux:select.option :value="$a->value">{{ $a->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:input wire:model="form.max_attempts" type="number" min="1" max="10" :label="__('Jumlah percobaan')" />
                            <flux:input wire:model="form.passing_score" type="number" min="0" max="100" :label="__('Nilai lulus (%)')" />
                            <flux:input wire:model="form.score_scale" type="number" min="10" :label="__('Skala skor')" :description="__('100 untuk quiz; tryout HSK 1–2 = 200.')" />
                            <flux:select wire:model="form.result_visibility" :label="__('Hasil ditampilkan')">
                                @foreach ($visibilities as $v)
                                    <flux:select.option :value="$v->value">{{ $v->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:select wire:model="form.reading_display" :label="__('Bacaan (pinyin/romaji)')">
                                @foreach ($displays as $d)
                                    <flux:select.option :value="$d->value">{{ $d->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                        <div class="flex flex-wrap gap-4">
                            <flux:switch wire:model="form.shuffle_questions" :label="__('Acak soal')" />
                            <flux:switch wire:model="form.shuffle_options" :label="__('Acak opsi')" />
                        </div>
                </div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2" x-data="{ confirming: false }" wire:key="quiz-actions-{{ $editingId ?? 'baru' }}">
                @if ($editingId && $editingAttempts === 0)
                    <div class="flex flex-wrap items-center gap-2" data-test="quiz-delete">
                        <flux:button variant="ghost" icon="trash" class="text-rica!" x-show="! confirming" x-on:click="confirming = true">{{ __('Hapus quiz') }}</flux:button>
                        <span x-show="confirming" x-cloak class="text-sm font-semibold text-rica">{{ __('Hapus quiz ini? Soal tetap ada di bank soal.') }}</span>
                        <flux:button variant="danger" size="sm" x-show="confirming" x-cloak wire:click="delete({{ $editingId }})">{{ __('Ya, hapus') }}</flux:button>
                        <flux:button variant="ghost" size="sm" x-show="confirming" x-cloak x-on:click="confirming = false">{{ __('Batal') }}</flux:button>
                    </div>
                @elseif ($editingId)
                    <p class="text-xs text-hutan/60 dark:text-santan/60">{{ __('Sudah dikerjakan :editing_attempts peserta, tidak bisa dihapus. Tutup quiz bila tidak dipakai.', ['editing_attempts' => $editingAttempts]) }}</p>
                @else
                    <span></span>
                @endif
                <div class="flex gap-2" x-show="! confirming">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ $editingId ? __('Simpan') : __('Lanjut pilih soal') }}</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>

    {{-- Import quiz dari Excel --}}
    <flux:modal wire:model.self="showImport" class="w-full max-w-lg">
        <form wire:submit="importQuiz" class="space-y-4" data-test="quiz-import-form">
            <div>
                <flux:heading size="lg">{{ __('Import quiz dari Excel') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Judul, jenis, pengaturan, dan soal diambil dari berkas. Quiz dibuat sebagai draf, soalnya masuk ke bank soal baru dengan nama yang sama.') }}</flux:text>
            </div>
            <ol class="list-decimal space-y-1 pl-6 text-sm text-hutan/80 dark:text-santan/80">
                <li>{{ __('Unduh templat, lalu isi lembar') }} <strong>{{ __('Pengaturan') }}</strong> {{ __('dan') }} <strong>{{ __('Soal') }}</strong>{{ __('. Contoh tiap tipe soal ada di lembar') }} <strong>{{ __('Contoh') }}</strong>.</li>
                <li>{{ __('Pilih kelas, sesi, dan jadwal di bawah, lalu unggah berkasnya.') }}</li>
                <li>{{ __('Untuk post test dengan soal sama, pakai tombol') }} <strong>{{ __('Duplikat') }}</strong> {{ __('di halaman pretest.') }}</li>
            </ol>
            <flux:button size="sm" icon="arrow-down-tray" :href="route('teach.quizzes.template')" data-test="quiz-template-download">{{ __('Unduh templat Excel') }}</flux:button>
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:select wire:model.live="importForm.classroom_id" :label="__('Kelas')">
                    @foreach ($classrooms as $c)
                        <flux:select.option :value="$c->id">{{ $c->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="importForm.learning_session_id" :label="__('Tautkan ke sesi (opsional)')">
                    <flux:select.option value="">{{ __('– Tidak ditautkan –') }}</flux:select.option>
                    @foreach ($importSessions as $s)
                        <flux:select.option :value="$s->id">{{ tanggal($s->date, 'j M') }} · {{ \Illuminate\Support\Str::limit($s->topic, 40) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="importForm.opens_at" type="datetime-local" :label="__('Dibuka')" />
                <flux:input wire:model="importForm.closes_at" type="datetime-local" :label="__('Ditutup')" />
            </div>
            <flux:input type="file" wire:model="importFile" accept=".xlsx,.xls" :label="__('Berkas Excel (.xlsx)')" />
            @if ($importErrors)
                <flux:callout icon="exclamation-triangle" color="red" :heading="__('Belum ada yang disimpan. Perbaiki berkas lalu unggah ulang:')" data-test="quiz-import-errors">
                    <flux:callout.text>
                        <ul class="list-disc space-y-0.5 pl-4">
                            @foreach (array_slice($importErrors, 0, 20) as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                            @if (count($importErrors) > 20)
                                <li>{{ __('… dan :count kesalahan lain.', ['count' => count($importErrors) - 20]) }}</li>
                            @endif
                        </ul>
                    </flux:callout.text>
                </flux:callout>
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="arrow-up-tray" wire:loading.attr="disabled" wire:target="importFile,importQuiz">{{ __('Import') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
