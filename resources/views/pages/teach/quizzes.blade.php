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
use Flux\Flux;
use Illuminate\Support\Facades\Validator;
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

    #[Url]
    public string $type = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public bool $showImport = false;

    /** @var array<string, mixed> */
    public array $importForm = [];

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $importFile = null;

    /** @var list<string> */
    public array $importErrors = [];

    public function mount(): void
    {
        $this->resetForm();
    }

    protected function classrooms()
    {
        $user = auth()->user();

        return Classroom::query()->active()->with('language')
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
    }

    public function create(): void
    {
        $this->authorize('create', Quiz::class);
        $this->resetErrorBag();
        $this->editingId = null;
        $this->resetForm();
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
        $this->showForm = true;
    }

    public function save(ManageQuiz $manage): void
    {
        $this->resetErrorBag();
        $quiz = $this->editingId ? Quiz::findOrFail($this->editingId) : null;
        $this->authorize($quiz ? 'update' : 'create', $quiz ?? Quiz::class);

        $validator = Validator::make($this->form, QuizRequest::rulesFor(), [], ['classroom_id' => 'kelas', 'title' => 'judul', 'opens_at' => 'waktu buka', 'closes_at' => 'waktu tutup', 'duration_minutes' => 'durasi', 'max_attempts' => 'jumlah percobaan', 'passing_score' => 'nilai lulus']);
        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn ($m, $k) => ['form.'.$k => $m])->all());
        }

        $classroom = $this->classrooms()->firstWhere('id', $this->form['classroom_id']);
        abort_unless($classroom, 403);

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

        Flux::toast(variant: 'success', text: 'Pengaturan quiz tersimpan.');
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
            'classroom_id' => 'kelas', 'learning_session_id' => 'sesi', 'opens_at' => 'waktu buka', 'closes_at' => 'waktu tutup', 'file' => 'berkas',
        ]);
        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->messages())
                ->mapWithKeys(fn ($m, $k) => [$k === 'file' ? 'importFile' : 'importForm.'.$k => $m])->all());
        }

        $classroom = $this->classrooms()->firstWhere('id', (int) $this->importForm['classroom_id']);
        abort_unless($classroom, 403);

        $sessionId = filled($this->importForm['learning_session_id'] ?? null) ? (int) $this->importForm['learning_session_id'] : null;
        if ($sessionId && ! $this->sessionsFor($classroom->id)->contains('id', $sessionId)) {
            $this->addError('importForm.learning_session_id', 'Sesi tidak ditemukan di kelas ini.');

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
        session()->flash('status', collect(['"'.$quiz->title.'" dibuat dari Excel dengan '.$quiz->questions()->count().' soal (draf). Periksa soal, lalu Terbitkan.'])->merge($result['warnings'])->implode(' '));
        $this->redirectRoute('teach.quizzes.show', ['quiz' => $quiz, 'tab' => 'soal'], navigate: true);
    }

    /**
     * Sesi kelas yang boleh dipilih pengajar ini (sama dengan pilihan di form quiz).
     *
     * @return \Illuminate\Support\Collection<int, LearningSession>
     */
    protected function sessionsFor(?int $classroomId): \Illuminate\Support\Collection
    {
        if (! $classroomId) {
            return collect();
        }

        return LearningSession::query()->forTeacher(auth()->user())->where('classroom_id', $classroomId)->orderByDesc('date')->limit(40)->get();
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
        Flux::toast(variant: 'success', text: 'Quiz "'.$quiz->title.'" dihapus. Soal-soalnya tetap ada di bank soal.');
    }

    public function with(): array
    {
        $classrooms = $this->classrooms();

        return [
            'quizzes' => Quiz::query()
                ->with('classroom')
                ->withCount(['questions', 'attempts as finished_count' => fn ($q) => $q->where('status', '!=', 'in_progress'), 'attempts as pending_count' => fn ($q) => $q->where('status', 'needs_grading')])
                ->whereIn('classroom_id', $classrooms->pluck('id'))
                ->when($this->classroom, fn ($q) => $q->where('classroom_id', $this->classroom))
                ->when($this->type, fn ($q) => $q->where('type', $this->type))
                ->latest()
                ->paginate(15),
            'classrooms' => $classrooms,
            'sessions' => $this->sessionsFor(filled($this->form['classroom_id'] ?? null) ? (int) $this->form['classroom_id'] : null),
            'importSessions' => $this->showImport ? $this->sessionsFor(filled($this->importForm['classroom_id'] ?? null) ? (int) $this->importForm['classroom_id'] : null) : collect(),
            'types' => QuizType::cases(),
            'aspects' => LanguageAspect::cases(),
            'visibilities' => ResultVisibility::cases(),
            'displays' => ReadingDisplay::cases(),
            'editingAttempts' => $this->editingId ? \App\Models\QuizAttempt::query()->where('quiz_id', $this->editingId)->count() : 0,
        ];
    }
}; ?>

<div>
    <x-page-header title="Quiz & ujian" subtitle="Quiz, pretest, posttest, dan tryout. Kunci jawaban tidak pernah dikirim ke peserta sebelum dikumpulkan.">
        <x-slot:actions>
            <flux:button icon="rectangle-stack" :href="route('teach.questions.index')" wire:navigate>Bank soal</flux:button>
            <flux:button icon="arrow-up-tray" wire:click="openImport" data-test="quiz-import-open">Import Excel</flux:button>
            <flux:button variant="primary" icon="plus" wire:click="create">Quiz baru</flux:button>
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <flux:callout class="mb-4" icon="check-circle" color="green" :text="session('status')" data-test="quiz-status" />
    @endif

    <div class="mb-4 grid gap-2 sm:grid-cols-3">
        <flux:select wire:model.live="classroom">
            <flux:select.option value="">Semua kelas saya</flux:select.option>
            @foreach ($classrooms as $c)
                <flux:select.option :value="$c->id">{{ $c->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="type">
            <flux:select.option value="">Semua jenis</flux:select.option>
            @foreach ($types as $t)
                <flux:select.option :value="$t->value">{{ $t->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="space-y-2">
        @forelse ($quizzes as $quiz)
            {{-- Tombol pengaturan di luar tautan kartu agar tidak ikut membuka halaman quiz. --}}
            <x-card wire:key="qz-{{ $quiz->id }}" class="transition hover:ring-woka-200 hover:shadow-sm">
                <div class="flex items-start justify-between gap-2">
                    <a href="{{ route('teach.quizzes.show', $quiz) }}" wire:navigate class="min-w-0 flex-1">
                        <p class="text-xs text-hutan/60 dark:text-santan/60">{{ $quiz->classroom->label() }} · {{ $quiz->opens_at ? tanggal_jam($quiz->opens_at) : 'Tanpa jadwal' }}{{ $quiz->closes_at ? ' – '.tanggal_jam($quiz->closes_at) : '' }}</p>
                        <p class="font-display text-lg font-bold">{{ $quiz->title }}</p>
                        <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                            <x-status-badge :status="$quiz->type" />
                            <x-status-badge :status="$quiz->status" />
                            <span>{{ $quiz->questions_count }} soal · {{ $quiz->duration_minutes }} menit · {{ $quiz->finished_count }} mengerjakan</span>
                            @if ($quiz->pending_count)<flux:badge size="sm" color="amber">{{ $quiz->pending_count }} perlu dinilai</flux:badge>@endif
                        </div>
                    </a>
                    <flux:button size="sm" variant="ghost" icon="cog-6-tooth" wire:click="edit({{ $quiz->id }})" aria-label="Pengaturan" class="shrink-0" />
                </div>
            </x-card>
        @empty
            <x-empty-state icon="pencil-square" title="Belum ada quiz" />
        @endforelse
    </div>
    <div class="mt-4">{{ $quizzes->links() }}</div>

    <flux:modal wire:model.self="showForm" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? 'Pengaturan quiz' : 'Quiz baru' }}</flux:heading>
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:select wire:model.live="form.classroom_id" label="Kelas" :disabled="$editingAttempts > 0">
                    @foreach ($classrooms as $c)
                        <flux:select.option :value="$c->id">{{ $c->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="form.type" label="Jenis">
                    @foreach ($types as $t)
                        <flux:select.option :value="$t->value">{{ $t->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:input wire:model="form.title" label="Judul" />
            <flux:textarea wire:model="form.instructions" label="Petunjuk" rows="2" />
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:select wire:model="form.learning_session_id" label="Tautkan ke sesi (opsional)" :description="$editingAttempts > 0 ? 'Nilai peserta ikut pindah bila sesi diganti.' : null">
                    <flux:select.option value="">– Tidak ditautkan –</flux:select.option>
                    @foreach ($sessions as $s)
                        <flux:select.option :value="$s->id">{{ tanggal($s->date, 'j M') }} · {{ \Illuminate\Support\Str::limit($s->topic, 40) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="form.aspect" label="Aspek">
                    @foreach ($aspects as $a)
                        <flux:select.option :value="$a->value">{{ $a->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.opens_at" type="datetime-local" label="Dibuka" />
                <flux:input wire:model="form.closes_at" type="datetime-local" label="Ditutup" />
                <flux:input wire:model="form.duration_minutes" type="number" min="1" label="Durasi (menit)" />
                <flux:input wire:model="form.max_attempts" type="number" min="1" max="10" label="Jumlah percobaan" />
                <flux:input wire:model="form.passing_score" type="number" min="0" max="100" label="Nilai lulus (%)" />
                <flux:input wire:model="form.score_scale" type="number" min="10" label="Skala skor" description="100 untuk quiz; tryout HSK 1–2 = 200." />
                <flux:select wire:model="form.result_visibility" label="Hasil ditampilkan">
                    @foreach ($visibilities as $v)
                        <flux:select.option :value="$v->value">{{ $v->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="form.reading_display" label="Bacaan (pinyin/romaji)">
                    @foreach ($displays as $d)
                        <flux:select.option :value="$d->value">{{ $d->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <div class="flex flex-wrap gap-4">
                <flux:switch wire:model="form.shuffle_questions" label="Acak soal" />
                <flux:switch wire:model="form.shuffle_options" label="Acak opsi" />
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2" x-data="{ confirming: false }" wire:key="quiz-actions-{{ $editingId ?? 'baru' }}">
                @if ($editingId && $editingAttempts === 0)
                    <div class="flex flex-wrap items-center gap-2" data-test="quiz-delete">
                        <flux:button variant="ghost" icon="trash" class="text-rica!" x-show="! confirming" x-on:click="confirming = true">Hapus quiz</flux:button>
                        <span x-show="confirming" x-cloak class="text-sm font-semibold text-rica">Hapus quiz ini? Soal tetap ada di bank soal.</span>
                        <flux:button variant="danger" size="sm" x-show="confirming" x-cloak wire:click="delete({{ $editingId }})">Ya, hapus</flux:button>
                        <flux:button variant="ghost" size="sm" x-show="confirming" x-cloak x-on:click="confirming = false">Batal</flux:button>
                    </div>
                @elseif ($editingId)
                    <p class="text-xs text-hutan/60 dark:text-santan/60">Sudah dikerjakan {{ $editingAttempts }} peserta, tidak bisa dihapus. Tutup quiz bila tidak dipakai.</p>
                @else
                    <span></span>
                @endif
                <div class="flex gap-2" x-show="! confirming">
                    <flux:modal.close><flux:button variant="ghost">Batal</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ $editingId ? 'Simpan' : 'Lanjut pilih soal' }}</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>

    {{-- Import quiz dari Excel --}}
    <flux:modal wire:model.self="showImport" class="w-full max-w-lg">
        <form wire:submit="importQuiz" class="space-y-4" data-test="quiz-import-form">
            <div>
                <flux:heading size="lg">Import quiz dari Excel</flux:heading>
                <flux:text class="mt-1">Judul, jenis, pengaturan, dan soal diambil dari berkas. Quiz dibuat sebagai draf, soalnya masuk ke bank soal baru dengan nama yang sama.</flux:text>
            </div>
            <ol class="list-decimal space-y-1 pl-6 text-sm text-hutan/80 dark:text-santan/80">
                <li>Unduh templat, lalu isi lembar <strong>Pengaturan</strong> dan <strong>Soal</strong>. Contoh tiap tipe soal ada di lembar <strong>Contoh</strong>.</li>
                <li>Pilih kelas, sesi, dan jadwal di bawah, lalu unggah berkasnya.</li>
                <li>Untuk post test dengan soal sama, pakai tombol <strong>Duplikat</strong> di halaman pretest.</li>
            </ol>
            <flux:button size="sm" icon="arrow-down-tray" :href="route('teach.quizzes.template')" data-test="quiz-template-download">Unduh templat Excel</flux:button>
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:select wire:model.live="importForm.classroom_id" label="Kelas">
                    @foreach ($classrooms as $c)
                        <flux:select.option :value="$c->id">{{ $c->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="importForm.learning_session_id" label="Tautkan ke sesi (opsional)">
                    <flux:select.option value="">– Tidak ditautkan –</flux:select.option>
                    @foreach ($importSessions as $s)
                        <flux:select.option :value="$s->id">{{ tanggal($s->date, 'j M') }} · {{ \Illuminate\Support\Str::limit($s->topic, 40) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="importForm.opens_at" type="datetime-local" label="Dibuka" />
                <flux:input wire:model="importForm.closes_at" type="datetime-local" label="Ditutup" />
            </div>
            <flux:input type="file" wire:model="importFile" accept=".xlsx,.xls" label="Berkas Excel (.xlsx)" />
            @if ($importErrors)
                <flux:callout icon="exclamation-triangle" color="red" heading="Belum ada yang disimpan. Perbaiki berkas lalu unggah ulang:" data-test="quiz-import-errors">
                    <flux:callout.text>
                        <ul class="list-disc space-y-0.5 pl-4">
                            @foreach (array_slice($importErrors, 0, 20) as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                            @if (count($importErrors) > 20)
                                <li>… dan {{ count($importErrors) - 20 }} kesalahan lain.</li>
                            @endif
                        </ul>
                    </flux:callout.text>
                </flux:callout>
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Batal</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="arrow-up-tray" wire:loading.attr="disabled" wire:target="importFile,importQuiz">Import</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
