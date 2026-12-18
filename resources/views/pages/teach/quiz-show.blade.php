<?php

use App\Actions\Quizzes\ManageQuiz;
use App\Actions\Quizzes\SaveQuestion;
use App\Enums\AttemptStatus;
use App\Enums\QuestionType;
use App\Enums\QuizStatus;
use App\Enums\QuizType;
use App\Http\Requests\QuizRequest;
use App\Models\LearningSession;
use App\Models\QuestionBank;
use App\Models\Quiz;
use App\Services\QuizAnalytics;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Detail quiz')] class extends Component {
    public Quiz $quiz;

    #[Url]
    public string $tab = 'soal';

    public ?int $bank = null;

    /** @var list<int> */
    public array $selected = [];

    public string $section = '';

    /** @var array<int, array{points: mixed, section: mixed}> */
    public array $pivots = [];

    /** Atur poin otomatis: 'rata' = total dibagi rata, 'jenis' = poin per jenis soal. */
    public string $pointMode = 'rata';

    public string $pointTotal = '100';

    /** @var array<string, string> jenis soal => poin */
    public array $typePoints = [];

    public bool $showDuplicate = false;

    /** @var array<string, mixed> */
    public array $dup = [];

    public bool $showRelocate = false;

    /** Tulis soal baru langsung dari halaman quiz. */
    public bool $showWrite = false;

    /** @var array<string, mixed> */
    public array $qform = [];

    /** Jenis soal yang bisa ditulis di sini; jenis lain (butuh audio/pasangan/nada) lewat Bank soal. */
    public const WRITE_TYPES = ['multiple_choice', 'true_false', 'short_answer', 'essay'];

    /** @var array<string, mixed> */
    public array $relocation = [];

    public function mount(Quiz $quiz): void
    {
        $this->authorize('manage', $quiz);
        $this->quiz = $quiz->load(['classroom.language', 'session']);
        $this->bank = QuestionBank::query()->where('language_id', $quiz->classroom->language_id)->value('id');
        $this->loadPivots();
    }

    protected function loadPivots(): void
    {
        $this->pivots = $this->quiz->questions()->get()->mapWithKeys(fn ($q) => [$q->id => ['points' => $q->pivot->points, 'section' => $q->pivot->section ?? '']])->all();
    }

    protected function run(callable $action, string $message): void
    {
        $this->authorize('manage', $this->quiz);

        try {
            $action();
            Flux::toast(variant: 'success', text: $message);
        } catch (\InvalidArgumentException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());
        }

        $this->quiz->refresh();
        $this->loadPivots();
    }

    /** Centang semua soal bank yang belum ada di quiz (atau kosongkan bila sudah tercentang semua). */
    public function toggleAll(): void
    {
        $this->authorize('manage', $this->quiz);
        $ids = $this->bank ? QuestionBank::find($this->bank)?->questions()->whereNotIn('questions.id', $this->quiz->questions()->pluck('questions.id'))->pluck('questions.id')->all() ?? [] : [];
        $this->selected = count($this->selected) === count($ids) ? [] : array_map('strval', $ids);
    }

    public function addSelected(ManageQuiz $manage): void
    {
        $this->run(fn () => $manage->addQuestions($this->quiz, $this->selected, $this->section), count($this->selected).' soal ditambahkan.');
        $this->selected = [];
    }

    public function remove(int $questionId, ManageQuiz $manage): void
    {
        $this->run(fn () => $manage->removeQuestion($this->quiz, $questionId), 'Soal dikeluarkan dari quiz.');
    }

    public function move(int $questionId, int $direction, ManageQuiz $manage): void
    {
        $this->run(fn () => $manage->move($this->quiz, $questionId, $direction), 'Urutan diperbarui.');
    }

    public function applyPoints(ManageQuiz $manage): void
    {
        $this->authorize('manage', $this->quiz);
        $this->resetErrorBag();
        $mode = $this->pointMode === 'jenis' ? 'jenis' : 'rata';
        $data = $mode === 'rata' ? ['total' => str_replace(',', '.', $this->pointTotal)] : ['types' => array_map(fn ($v) => $v === '' ? null : str_replace(',', '.', (string) $v), $this->typePoints)];

        $validator = Validator::make($data, QuizRequest::pointsRules($mode), [], ['total' => 'total poin', 'types.*' => 'poin']);
        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn ($m, $k) => [$k === 'total' ? 'pointTotal' : 'typePoints.'.substr($k, 6) => $m])->all());
        }

        if ($mode === 'rata') {
            $this->run(function () use ($manage, $data) {
                $each = $manage->distributePoints($this->quiz, (float) $data['total']);
                $this->pointTotal = (string) (float) $data['total'];

                return $each;
            }, 'Poin dibagi rata: total '.angka((float) $data['total'], 2).' poin, setiap jawaban benar bernilai sama.');
        } else {
            $this->run(fn () => $manage->setPointsByType($this->quiz, $data['types']), 'Poin per jenis soal diterapkan.');
        }
    }

    public function resetPoints(ManageQuiz $manage): void
    {
        $this->run(fn () => $manage->resetPoints($this->quiz), 'Poin dikembalikan ke nilai di bank soal.');
    }

    public function savePivot(int $questionId, ManageQuiz $manage): void
    {
        $pivot = $this->pivots[$questionId] ?? [];
        $points = is_numeric($pivot['points'] ?? null) ? (float) $pivot['points'] : null;
        $this->run(fn () => $manage->updatePivot($this->quiz, $questionId, $points, $pivot['section'] ?? null), 'Tersimpan.');
    }

    protected function resetQuestionForm(?string $type = null, ?string $bank = null): void
    {
        $this->qform = [
            'type' => $type ?? QuestionType::MultipleChoice->value,
            'body' => '',
            'reading' => '',
            'points' => 1,
            'explanation' => '',
            'options' => array_fill(0, 4, ['body' => '', 'reading' => '']),
            'correct_index' => 0,
            'accepted_answers' => [''],
            'correct_bool' => '1',
            'bank' => $bank ?? $this->defaultWriteBank(),
        ];
    }

    /** Bank soal bahasa kelas ini yang boleh diubah pengajar. */
    protected function writableBanks(): \Illuminate\Support\Collection
    {
        $user = auth()->user();

        return QuestionBank::query()->where('language_id', $this->quiz->classroom->language_id)
            ->where(fn ($q) => $q->where('teacher_id', $user->id)->orWhereNull('teacher_id'))
            ->orderBy('name')->get();
    }

    /** Bank tujuan bawaan: bank yang sedang dipilih bila miliknya, lalu bank bernama quiz ini, selain itu bank baru. */
    protected function defaultWriteBank(): string
    {
        $banks = $this->writableBanks();
        $bank = $banks->firstWhere('id', $this->bank) ?? $banks->firstWhere('name', Str::limit($this->quiz->title, 250, ''));

        return $bank ? (string) $bank->id : 'new';
    }

    public function openWrite(): void
    {
        $this->authorize('manage', $this->quiz);
        $this->resetErrorBag();
        $this->resetQuestionForm();
        $this->showWrite = true;
    }

    public function addWriteOption(): void
    {
        if (count($this->qform['options']) < 8) {
            $this->qform['options'][] = ['body' => '', 'reading' => ''];
        }
    }

    public function removeWriteOption(int $index): void
    {
        if (count($this->qform['options']) <= 2) {
            return;
        }
        unset($this->qform['options'][$index]);
        $this->qform['options'] = array_values($this->qform['options']);
        $correct = (int) $this->qform['correct_index'];
        $this->qform['correct_index'] = $index < $correct ? $correct - 1 : min($correct, count($this->qform['options']) - 1);
    }

    public function addWriteAccepted(): void
    {
        if (count($this->qform['accepted_answers']) < 10) {
            $this->qform['accepted_answers'][] = '';
        }
    }

    /** Simpan soal ke bank soal lalu langsung masukkan ke quiz ini. $again: form tetap terbuka untuk soal berikutnya. */
    public function saveWrite(bool $again = false): void
    {
        $this->authorize('manage', $this->quiz);
        $this->resetErrorBag();

        if ($this->quiz->attempts()->exists()) {
            Flux::toast(variant: 'danger', text: 'Soal terkunci karena quiz sudah dikerjakan peserta.');

            return;
        }

        $data = $this->qform;
        if (! in_array($data['type'] ?? null, self::WRITE_TYPES, true)) {
            $this->addError('qform.type', 'Jenis soal ini dibuat lewat Bank soal.');

            return;
        }
        foreach ($data['options'] as $i => $option) {
            $data['options'][$i]['is_correct'] = $i === (int) $data['correct_index'];
        }

        $validator = Validator::make($data, QuizRequest::questionRules(), [], ['body' => 'pertanyaan', 'points' => 'poin']);
        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn ($m, $k) => ['qform.'.$k => $m])->all());
        }

        $bank = null;
        if (($data['bank'] ?? 'new') !== 'new') {
            $bank = $this->writableBanks()->firstWhere('id', (int) $data['bank']);
            if (! $bank) {
                $this->addError('qform.bank', 'Pilih bank soal milik ngana atau bank baru.');

                return;
            }
        }

        try {
            [$bank, $question] = DB::transaction(function () use ($bank, $data) {
                $classroom = $this->quiz->classroom;
                $bank ??= QuestionBank::create([
                    'teacher_id' => auth()->id(),
                    'language_id' => $classroom->language_id,
                    'name' => Str::limit($this->quiz->title, 250, ''),
                    'level' => $classroom->level,
                    'topic' => $this->quiz->type->label(),
                ]);
                $question = app(SaveQuestion::class)->handle($bank, $data);
                app(ManageQuiz::class)->addQuestions($this->quiz, [$question->id], $this->section);

                return [$bank, $question];
            });
        } catch (\InvalidArgumentException $e) {
            $this->addError('qform.options', $e->getMessage());

            return;
        }

        $this->quiz->refresh();
        $this->loadPivots();
        Flux::toast(variant: 'success', text: 'Soal masuk ke quiz dan tersimpan di bank "'.$bank->name.'".');

        if ($again) {
            $this->resetQuestionForm($data['type'], (string) $bank->id);
        } else {
            $this->showWrite = false;
        }
    }

    public function publish(ManageQuiz $manage): void
    {
        $this->run(fn () => $manage->publish($this->quiz), 'Quiz diterbitkan. Peserta mendapat notifikasi.');
    }

    /** Reset pengerjaan seorang peserta agar ia boleh mengerjakan ulang. */
    public function resetAttempt(int $attemptId, \App\Actions\Quizzes\ResetQuizAttempt $reset): void
    {
        $this->authorize('manage', $this->quiz);
        $attempt = $this->quiz->attempts()->with('user')->findOrFail($attemptId);
        $reset->handle($attempt, auth()->user());
        $this->quiz->refresh();
        $this->loadPivots();
        Flux::toast(variant: 'success', text: 'Pengerjaan '.$attempt->user->name.' di-reset. Peserta bisa mengerjakan ulang dan sudah diberi tahu.');
    }

    public function deleteQuiz(ManageQuiz $manage): void
    {
        $this->authorize('manage', $this->quiz);

        try {
            $manage->delete($this->quiz);
        } catch (\InvalidArgumentException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        session()->flash('status', 'Quiz "'.$this->quiz->title.'" dihapus. Soal-soalnya tetap ada di bank soal.');
        $this->redirectRoute('teach.quizzes.index', navigate: true);
    }

    public function close(ManageQuiz $manage): void
    {
        $this->run(fn () => $manage->close($this->quiz), 'Quiz ditutup.');
    }

    public function release(ManageQuiz $manage): void
    {
        $this->run(fn () => $manage->releaseResults($this->quiz), 'Hasil dirilis ke peserta.');
    }

    /** Judul mengikuti jenis: "Pre-test: X" ↔ "Post-test: X". Jenis lain tidak diubah. */
    protected static function retitle(string $title, string $type): string
    {
        $base = preg_replace('/^(pre|post)[\s-]?test\s*:\s*/i', '', $title);

        return match ($type) {
            QuizType::Pretest->value => 'Pre-test: '.$base,
            QuizType::Posttest->value => 'Post-test: '.$base,
            default => $title,
        };
    }

    /** Sesi di kelas quiz ini (tim pengajar kelas boleh mengelola quiz-nya). */
    protected function sessionOptions()
    {
        return LearningSession::query()->where('classroom_id', $this->quiz->classroom_id)->orderByDesc('date')->orderByDesc('start_time')->get();
    }

    protected function sessionInClassroom(mixed $id): ?LearningSession
    {
        return filled($id) ? LearningSession::query()->where('classroom_id', $this->quiz->classroom_id)->find($id) : null;
    }

    /** @param array<string, list<string>> $errors */
    protected function failWith(string $prefix, array $errors): never
    {
        throw ValidationException::withMessages(collect($errors)->mapWithKeys(fn ($m, $k) => [$prefix.'.'.$k => $m])->all());
    }

    public function openDuplicate(): void
    {
        $this->authorize('manage', $this->quiz);
        $this->authorize('create', Quiz::class);
        $this->resetErrorBag();
        $type = match ($this->quiz->type) {
            QuizType::Pretest => QuizType::Posttest->value,
            QuizType::Posttest => QuizType::Pretest->value,
            default => $this->quiz->type->value,
        };
        $title = in_array($type, [QuizType::Pretest->value, QuizType::Posttest->value], true) && $type !== $this->quiz->type->value
            ? self::retitle($this->quiz->title, $type)
            : $this->quiz->title.' (salinan)';
        $this->dup = [
            'type' => $type,
            'title' => $title,
            'learning_session_id' => $this->quiz->learning_session_id ?? '',
            'opens_at' => $this->quiz->opens_at?->format('Y-m-d\TH:i') ?? '',
            'closes_at' => $this->quiz->closes_at?->format('Y-m-d\TH:i') ?? '',
        ];
        $this->showDuplicate = true;
    }

    public function updatedDupType(string $value): void
    {
        $this->dup['title'] = self::retitle((string) ($this->dup['title'] ?? ''), $value);
    }

    public function duplicate(ManageQuiz $manage): void
    {
        $this->authorize('manage', $this->quiz);
        $this->authorize('create', Quiz::class);
        $this->resetErrorBag();

        $validator = Validator::make($this->dup, QuizRequest::duplicateRules(), [], ['title' => 'judul', 'opens_at' => 'waktu buka', 'closes_at' => 'waktu tutup', 'learning_session_id' => 'sesi']);
        if ($validator->fails()) {
            $this->failWith('dup', $validator->errors()->messages());
        }
        $data = $validator->validated();
        if (filled($data['learning_session_id'] ?? null) && ! $this->sessionInClassroom($data['learning_session_id'])) {
            $this->failWith('dup', ['learning_session_id' => ['Sesi harus di kelas yang sama.']]);
        }

        $copy = $manage->duplicate($this->quiz, auth()->user(), $data);
        session()->flash('status', 'Quiz diduplikat sebagai draf dengan '.$copy->questions()->count().' soal yang sama. Periksa jadwalnya lalu terbitkan.');
        $this->redirectRoute('teach.quizzes.show', ['quiz' => $copy, 'tab' => 'soal'], navigate: true);
    }

    public function openRelocate(): void
    {
        $this->authorize('manage', $this->quiz);
        $this->resetErrorBag();
        $this->relocation = [
            'learning_session_id' => $this->quiz->learning_session_id ?? '',
            'type' => $this->quiz->type->value,
            'title' => $this->quiz->title,
        ];
        $this->showRelocate = true;
    }

    public function updatedRelocationType(string $value): void
    {
        $this->relocation['title'] = self::retitle((string) ($this->relocation['title'] ?? ''), $value);
    }

    public function relocate(ManageQuiz $manage): void
    {
        $this->authorize('manage', $this->quiz);
        $this->resetErrorBag();

        $validator = Validator::make($this->relocation, QuizRequest::relocateRules(), [], ['title' => 'judul', 'learning_session_id' => 'sesi']);
        if ($validator->fails()) {
            $this->failWith('relocation', $validator->errors()->messages());
        }
        $data = $validator->validated();
        $session = $this->sessionInClassroom($data['learning_session_id'] ?? null);
        if (filled($data['learning_session_id'] ?? null) && ! $session) {
            $this->failWith('relocation', ['learning_session_id' => ['Sesi harus di kelas yang sama.']]);
        }

        $manage->relocate($this->quiz, $session, QuizType::from($data['type']), $data['title']);
        $this->quiz->load('session');
        $this->showRelocate = false;
        $graded = $this->quiz->attempts()->where('status', AttemptStatus::Graded)->distinct()->count('user_id');
        Flux::toast(variant: 'success', text: $session
            ? 'Tersimpan. Nilai '.$graded.' peserta kini tercatat di sesi '.tanggal($session->date, 'j M').' · '.$session->topic.'.'
            : 'Tersimpan. Quiz tidak lagi ditautkan ke sesi, jadi nilainya tidak masuk nilai sesi.');
    }

    public function with(): array
    {
        $questions = $this->quiz->questions()->with('options')->get();
        $data = [
            'questions' => $questions,
            'totalPoints' => $questions->sum(fn ($q) => $this->quiz->pointsFor($q)),
            'locked' => $this->quiz->attempts()->exists(),
            'isCjk' => $this->quiz->classroom->language->isCjk(),
            'tabs' => ['soal' => 'Soal', 'hasil' => 'Hasil', 'analisis' => 'Analisis butir'] + (in_array($this->quiz->type, [QuizType::Pretest, QuizType::Posttest], true) ? ['ngain' => 'N-Gain'] : []),
            'sessionOptions' => $this->showDuplicate || $this->showRelocate ? $this->sessionOptions() : collect(),
            'types' => QuizType::cases(),
            'writeBanks' => $this->showWrite ? $this->writableBanks() : collect(),
            'gradedCount' => $this->showRelocate ? $this->quiz->attempts()->where('status', AttemptStatus::Graded)->distinct()->count('user_id') : 0,
        ];

        if ($this->tab === 'soal') {
            // Jenis soal di quiz ini untuk pengaturan poin per jenis.
            $data['typeCounts'] = $questions->groupBy(fn ($q) => $q->type->value)->map->count();
            foreach ($data['typeCounts'] as $type => $count) {
                $this->typePoints[$type] ??= (string) (float) $this->quiz->pointsFor($questions->first(fn ($q) => $q->type->value === $type));
            }
            $data['banks'] = QuestionBank::query()->where('language_id', $this->quiz->classroom->language_id)->withCount('questions')->orderBy('name')->get();
            $data['bankQuestions'] = $this->bank ? QuestionBank::find($this->bank)?->questions()->whereNotIn('questions.id', $questions->pluck('id'))->get() ?? collect() : collect();
        }

        if ($this->tab === 'hasil') {
            $data['attempts'] = $this->quiz->attempts()->with('user.profile')->orderBy('user_id')->orderBy('id')->get();
            $data['notAttempted'] = $this->quiz->classroom->participants()->whereNotIn('users.id', $data['attempts']->pluck('user_id'))->orderBy('name')->get();
        }

        if ($this->tab === 'analisis') {
            $data['items'] = app(QuizAnalytics::class)->itemAnalysis($this->quiz);
        }

        if ($this->tab === 'ngain') {
            $data['ngain'] = app(QuizAnalytics::class)->nGain($this->quiz->classroom);
        }

        return $data;
    }
}; ?>

<div>
    @if ($isCjk)<x-cjk-fonts />@endif

    <x-page-header :title="$quiz->title" :back="route('teach.quizzes.index')"
                   :subtitle="$quiz->classroom->label().' · '.$quiz->duration_minutes.' menit · '.$questions->count().' soal · '.angka($totalPoints, 1).' poin'">
        <x-slot:actions>
            <x-status-badge :status="$quiz->type" size="lg" />
            <x-status-badge :status="$quiz->status" size="lg" />
            <flux:button icon="cog-6-tooth" :href="route('teach.quizzes.index', ['ubah' => $quiz->id])" wire:navigate data-test="quiz-settings">Pengaturan</flux:button>
            <flux:button icon="printer" :href="route('teach.quizzes.print', ['quiz' => $quiz, 'bagian' => $tab === 'hasil' ? 'hasil' : 'soal'])" wire:navigate data-test="quiz-print">Cetak</flux:button>
            <flux:button icon="arrow-down-tray" :href="route('teach.quizzes.excel', $quiz)" data-test="quiz-excel">Excel</flux:button>
            <flux:button icon="document-duplicate" wire:click="openDuplicate" data-test="quiz-duplicate">Duplikat</flux:button>
            <flux:button icon="arrows-right-left" wire:click="openRelocate" data-test="quiz-relocate">Pindah sesi/jenis</flux:button>
            @if ($quiz->status === QuizStatus::Draft)
                <flux:button variant="primary" icon="paper-airplane" wire:click="publish">Terbitkan</flux:button>
            @elseif ($quiz->status === QuizStatus::Published)
                <x-confirm-button action="close" label="Tutup quiz" icon="lock-closed" variant="danger" size="base" title="Tutup quiz sekarang?" message="Peserta tidak bisa memulai attempt baru." confirmLabel="Tutup" />
            @endif
            @if ($quiz->result_visibility === \App\Enums\ResultVisibility::Manual && ! $quiz->results_released_at)
                <flux:button icon="eye" wire:click="release">Rilis hasil</flux:button>
            @endif
            @if (! $quiz->attempts()->exists())
                <x-confirm-button action="deleteQuiz" label="Hapus" icon="trash" variant="danger" size="base" data-test="quiz-delete"
                                  title="Hapus quiz ini?" message="Quiz yang belum dikerjakan siapa pun akan dihapus. Soal-soalnya tetap tersimpan di bank soal." confirmLabel="Ya, hapus" />
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <flux:callout class="mb-4" icon="check-circle" color="green" :text="session('status')" data-test="quiz-show-status" />
    @endif

    @if ($quiz->session)
        <a href="{{ route('teach.sessions.show', ['session' => $quiz->session, 'tab' => 'quiz']) }}" wire:navigate data-test="quiz-session-link"
           class="mb-4 inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-woka hover:underline dark:text-woka-light">
            <flux:icon.calendar-days variant="micro" />
            Sesi {{ tanggal($quiz->session->date, 'j M') }} · {{ \Illuminate\Support\Str::limit($quiz->session->topic, 60) }}
        </a>
    @endif

    @if ($quiz->status === QuizStatus::Draft)
        @php
            $hasQuestions = $questions->isNotEmpty();
            $closesPast = (bool) $quiz->closes_at?->isPast();
            $schedule = $quiz->opens_at ? tanggal_jam($quiz->opens_at).($quiz->closes_at ? ' – '.tanggal_jam($quiz->closes_at) : '') : 'tanpa jadwal, langsung dibuka saat terbit';
            $steps = [
                ['label' => 'Isi soal', 'done' => $hasQuestions, 'text' => $hasQuestions ? $questions->count().' soal di quiz ini.' : 'Tambah dari bank soal atau tulis soal baru.'],
                ['label' => 'Cek poin & jadwal', 'done' => $hasQuestions && $totalPoints > 0 && ! $closesPast, 'text' => ($hasQuestions ? 'Total '.angka($totalPoints, 1).' poin · ' : 'Jadwal: ').$schedule.'.'],
                ['label' => 'Terbitkan', 'done' => false, 'text' => 'Peserta mendapat notifikasi dan bisa mengerjakan sesuai jadwal.'],
            ];
        @endphp
        <x-card class="mb-4" data-test="draft-steps">
            <p class="mb-3 text-sm font-semibold">Masih draf, belum terlihat peserta.</p>
            <ol class="grid gap-3 sm:grid-cols-3">
                @foreach ($steps as $i => $step)
                    <li class="flex gap-2.5" wire:key="step-{{ $i }}">
                        <span @class(['grid size-7 shrink-0 place-items-center rounded-full text-sm font-bold', 'bg-woka text-white' => $step['done'], 'ring-1 ring-woka-200 text-hutan/70 dark:ring-hutan-700 dark:text-santan/70' => ! $step['done']])>
                            @if ($step['done'])
                                <flux:icon.check variant="micro" /><span class="sr-only">Selesai:</span>
                            @else
                                {{ $i + 1 }}
                            @endif
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold">{{ $step['label'] }}</p>
                            <p class="text-xs text-hutan/60 dark:text-santan/60">{{ $step['text'] }}</p>
                            @if ($i === 1)
                                @if ($closesPast)
                                    <p class="mt-1 text-xs font-semibold text-rica">Waktu tutup sudah lewat. Ubah jadwal sebelum menerbitkan.</p>
                                @endif
                                <a href="{{ route('teach.quizzes.index', ['ubah' => $quiz->id]) }}" wire:navigate class="mt-1 inline-block text-xs font-semibold text-woka hover:underline dark:text-woka-light">Ubah jadwal</a>
                            @elseif ($i === 2 && $hasQuestions)
                                <flux:button size="sm" variant="primary" icon="paper-airplane" class="mt-2" wire:click="publish" data-test="draft-publish">Terbitkan</flux:button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </x-card>
    @endif

    <div class="mb-4 flex gap-1 overflow-x-auto rounded-xl bg-white p-1 ring-1 ring-woka-100 dark:bg-hutan-900 dark:ring-hutan-800" role="tablist">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                    @class(['min-h-11 flex-1 whitespace-nowrap rounded-lg px-3 text-sm font-semibold', 'bg-woka text-white' => $tab === $key, 'text-hutan/70 dark:text-santan/70 hover:bg-woka-50 dark:text-santan/70' => $tab !== $key])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'soal')
        @if ($locked)
            <flux:callout icon="lock-closed" class="mb-4" text="Soal terkunci karena quiz sudah dikerjakan peserta." />
        @endif
        <div class="grid gap-4 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
            <div class="space-y-2">
                @if (! $locked && $questions->isNotEmpty())
                    <x-card x-data="{ open: false }" data-test="auto-points">
                        <button type="button" class="flex w-full items-center justify-between gap-2 text-left" x-on:click="open = ! open">
                            <span class="flex items-center gap-2 font-semibold"><flux:icon.calculator class="size-5 text-woka" /> Atur poin otomatis</span>
                            <span class="text-xs text-hutan/60 dark:text-santan/60">{{ $questions->count() }} soal · total {{ angka($totalPoints, 2) }} poin <flux:icon.chevron-down variant="micro" class="inline transition" x-bind:class="open && 'rotate-180'" /></span>
                        </button>
                        <div x-show="open" x-collapse class="mt-3 space-y-3">
                            <flux:radio.group wire:model.live="pointMode" variant="segmented" aria-label="Cara mengatur poin">
                                <flux:radio value="rata">Sama rata</flux:radio>
                                <flux:radio value="jenis">Per jenis soal</flux:radio>
                            </flux:radio.group>

                            @if ($pointMode === 'jenis')
                                <div class="grid gap-2 sm:grid-cols-2">
                                    @foreach ($typeCounts as $type => $count)
                                        <div wire:key="tp-{{ $type }}">
                                            <flux:input wire:model="typePoints.{{ $type }}" inputmode="decimal" :label="\App\Enums\QuestionType::from($type)->label().' ('.$count.' soal)'" description="Poin per soal" />
                                            <flux:error name="typePoints.{{ $type }}" />
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <div>
                                    <flux:input wire:model.live.debounce.400ms="pointTotal" inputmode="decimal" label="Total poin quiz" class="max-w-40" />
                                    <flux:error name="pointTotal" />
                                    @php
                                        $perQuestion = is_numeric(str_replace(',', '.', $pointTotal)) ? (float) str_replace(',', '.', $pointTotal) / $questions->count() : null;
                                    @endphp
                                    <p class="mt-1 text-xs text-hutan/60 dark:text-santan/60">
                                        Dibagi rata ke {{ $questions->count() }} soal{{ $perQuestion ? ' ≈ '.angka($perQuestion, 2).' poin per soal' : '' }}. Setiap jawaban benar bernilai sama; jumlahnya pas sesuai total.
                                    </p>
                                </div>
                            @endif

                            <div class="flex flex-wrap items-center gap-2">
                                <flux:button variant="primary" size="sm" icon="check" wire:click="applyPoints">Terapkan ke semua soal</flux:button>
                                <flux:button variant="ghost" size="sm" wire:click="resetPoints">Pakai poin dari bank soal</flux:button>
                            </div>
                        </div>
                    </x-card>
                @endif
                @forelse ($questions as $i => $question)
                    <x-card wire:key="qq-{{ $question->id }}">
                        <div class="flex items-start gap-3">
                            <span class="font-display text-lg font-bold text-hutan/50 dark:text-santan/50">{{ $i + 1 }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="mb-1 flex flex-wrap gap-1"><x-status-badge :status="$question->type" /></div>
                                <x-reading-text :text="\Illuminate\Support\Str::limit($question->body, 160)" :reading="$question->reading" :display="$quiz->reading_display" as="p" class="font-semibold" />
                                @unless ($locked)
                                    <div class="mt-2 flex flex-wrap items-end gap-2">
                                        <flux:input size="sm" wire:model="pivots.{{ $question->id }}.points" :placeholder="'poin '.angka($question->points, 1)" class="w-24" />
                                        @if ($quiz->type === QuizType::Tryout)
                                            <flux:input size="sm" wire:model="pivots.{{ $question->id }}.section" placeholder="Bagian (听力/阅读)" class="w-40" />
                                        @endif
                                        <flux:button size="sm" wire:click="savePivot({{ $question->id }})">Simpan</flux:button>
                                    </div>
                                @else
                                    <p class="mt-1 text-xs text-hutan/60 dark:text-santan/60">{{ angka($quiz->pointsFor($question), 1) }} poin {{ $question->pivot->section ? '· '.$question->pivot->section : '' }}</p>
                                @endunless
                            </div>
                            @unless ($locked)
                                <div class="flex shrink-0 flex-col">
                                    <flux:button size="xs" variant="ghost" icon="chevron-up" wire:click="move({{ $question->id }}, -1)" aria-label="Naik" />
                                    <flux:button size="xs" variant="ghost" icon="chevron-down" wire:click="move({{ $question->id }}, 1)" aria-label="Turun" />
                                    <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="remove({{ $question->id }})" aria-label="Keluarkan" />
                                </div>
                            @endunless
                        </div>
                    </x-card>
                @empty
                    <x-empty-state icon="rectangle-stack" title="Belum ada soal" description="Tulis soal baru atau pilih dari bank soal." />
                @endforelse
            </div>

            @unless ($locked)
                <div class="space-y-4">
                <x-card data-test="quiz-write">
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold">Tulis soal baru</p>
                            <p class="text-xs text-hutan/60 dark:text-santan/60">Langsung masuk quiz ini dan tersimpan di bank soal.</p>
                        </div>
                        <flux:button variant="primary" icon="pencil-square" wire:click="openWrite" class="shrink-0" data-test="quiz-write-open">Tulis</flux:button>
                    </div>
                </x-card>
                <x-card title="Tambah dari bank soal">
                    <flux:select wire:model.live="bank" class="mb-3">
                        @foreach ($banks as $b)
                            <flux:select.option :value="$b->id">{{ $b->name }} ({{ $b->questions_count }})</flux:select.option>
                        @endforeach
                    </flux:select>
                    @if ($quiz->type === QuizType::Tryout)
                        <flux:input wire:model="section" label="Bagian untuk soal terpilih" placeholder="听力 Listening" class="mb-3" />
                    @endif
                    @if ($bankQuestions->isNotEmpty())
                        <div class="mb-2 flex items-center justify-between gap-2 text-sm">
                            <button type="button" wire:click="toggleAll" class="font-semibold text-woka hover:underline dark:text-woka-light">
                                {{ count($selected) === $bankQuestions->count() ? 'Batal pilih semua' : 'Pilih semua ('.$bankQuestions->count().')' }}
                            </button>
                            <span class="text-hutan/60 dark:text-santan/60">{{ count($selected) }} terpilih</span>
                        </div>
                    @endif
                    <div class="max-h-[60vh] space-y-1 overflow-y-auto">
                        @forelse ($bankQuestions as $bq)
                            <label class="flex items-start gap-2 rounded-lg p-2 hover:bg-woka-50 dark:hover:bg-hutan-800" wire:key="bq-{{ $bq->id }}">
                                <input type="checkbox" wire:model="selected" value="{{ $bq->id }}" class="mt-1 size-5 shrink-0 accent-woka">
                                <span class="min-w-0 text-sm">
                                    <x-status-badge :status="$bq->type" />
                                    <span class="mt-0.5 block">{{ \Illuminate\Support\Str::limit($bq->body, 120) }}@if ($bq->media_path) <flux:icon :name="$bq->hasImage() ? 'photo' : 'musical-note'" variant="micro" class="inline text-woka" />@endif</span>
                                </span>
                            </label>
                        @empty
                            <p class="text-sm text-hutan/60 dark:text-santan/60">Tidak ada soal tersisa di bank ini. <a href="{{ route('teach.questions.index') }}" wire:navigate class="font-semibold text-woka">Buka bank soal</a></p>
                        @endforelse
                    </div>
                    @if ($bankQuestions->isNotEmpty())
                        <flux:button class="mt-3 w-full" variant="primary" icon="plus" wire:click="addSelected">Tambahkan terpilih</flux:button>
                    @endif
                </x-card>
                </div>
            @endunless
        </div>
    @elseif ($tab === 'hasil')
        <div class="table-scroll">
            <table>
                <thead><tr><th>Peserta</th><th>Mulai</th><th>Status</th><th>Skor</th><th>%</th>@if ($quiz->type === QuizType::Tryout)<th>Skala</th><th>Target</th>@endif<th>Pindah tab</th><th class="text-right">Aksi</th></tr></thead>
                <tbody>
                    @foreach ($attempts as $attempt)
                        <tr wire:key="at-{{ $attempt->id }}">
                            <td class="font-semibold">{{ $attempt->user->name }}</td>
                            <td>{{ tanggal_jam($attempt->started_at) }}</td>
                            <td>
                                <x-status-badge :status="$attempt->status" />
                                @if ($attempt->auto_submitted)<flux:badge size="sm" color="zinc">otomatis</flux:badge>@endif
                            </td>
                            <td>{{ $attempt->score !== null ? angka($attempt->score, 1).'/'.angka($attempt->max_score, 1) : '–' }}</td>
                            <td @class(['font-bold', 'text-woka' => $attempt->passed(), 'text-rica' => $attempt->percentage !== null && ! $attempt->passed()])>{{ $attempt->percentage !== null ? angka($attempt->percentage, 1) : '–' }}</td>
                            @if ($quiz->type === QuizType::Tryout)
                                <td>{{ $attempt->scaledScore() !== null ? angka($attempt->scaledScore()).'/'.$quiz->score_scale : '–' }}</td>
                                <td>{{ $attempt->user->profile?->target_score ?? '–' }}</td>
                            @endif
                            <td>
                                @if ($attempt->tab_switch_count)
                                    <flux:badge size="sm" :color="$attempt->tab_switch_count >= 3 ? 'red' : 'amber'">{{ $attempt->tab_switch_count }}×</flux:badge>
                                @else – @endif
                            </td>
                            <td class="text-right">
                                <x-confirm-button action="resetAttempt({{ $attempt->id }})" label="Reset" icon="arrow-path" variant="filled" size="xs" data-test="reset-{{ $attempt->id }}"
                                                  title="Reset pengerjaan {{ $attempt->user->name }}?"
                                                  message="Jawaban pada pengerjaan ini disembunyikan dan tidak dihitung, lalu peserta boleh mengerjakan ulang selama quiz masih dibuka. Peserta diberi tahu." confirmLabel="Ya, reset" />
                            </td>
                        </tr>
                    @endforeach
                    @foreach ($notAttempted as $user)
                        <tr wire:key="na-{{ $user->id }}" class="text-hutan/50 dark:text-santan/50">
                            <td>{{ $user->name }}</td><td colspan="{{ $quiz->type === QuizType::Tryout ? 8 : 6 }}">Belum mengerjakan</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($attempts->where('status', AttemptStatus::NeedsGrading)->isNotEmpty())
            <flux:button class="mt-3" variant="primary" icon="inbox-stack" :href="route('teach.grading', ['quiz' => $quiz->id])" wire:navigate>Nilai jawaban esai/berbicara</flux:button>
        @endif
    @elseif ($tab === 'analisis')
        @if ($items->isEmpty())
            <x-empty-state icon="chart-bar" title="Belum ada attempt yang dinilai" />
        @else
            <div class="table-scroll">
                <table>
                    <thead><tr><th>#</th><th>Soal</th><th>Kesukaran (p)</th><th>Daya pembeda (D)</th></tr></thead>
                    <tbody>
                        @foreach ($items as $i => $item)
                            <tr wire:key="ia-{{ $i }}">
                                <td>{{ $i + 1 }}</td>
                                <td class="max-w-md">{{ \Illuminate\Support\Str::limit($item['question']->body, 80) }}</td>
                                <td>{{ angka($item['difficulty'], 2) }} · <span class="text-xs">{{ $item['difficulty_label'] }}</span></td>
                                <td @class(['text-rica' => $item['discrimination'] < 0.2])>{{ angka($item['discrimination'], 2) }} · <span class="text-xs">{{ $item['discrimination_label'] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-hutan/60 dark:text-santan/60">Kesukaran: proporsi skor (mudah &gt; 0,7; sukar &lt; 0,3). Daya pembeda: selisih proporsi kelompok atas dan bawah 27%.</p>
        @endif
    @elseif ($tab === 'ngain')
        <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <x-stat label="Rata-rata pretest" :value="$ngain['pre_avg'] !== null ? angka($ngain['pre_avg'], 1) : '–'" icon="arrow-down-circle" tone="kunyit" />
            <x-stat label="Rata-rata posttest" :value="$ngain['post_avg'] !== null ? angka($ngain['post_avg'], 1) : '–'" icon="arrow-up-circle" />
            <x-stat label="N-Gain kelas" :value="$ngain['average'] !== null ? angka($ngain['average'], 2) : '–'" icon="arrow-trending-up" />
            <x-stat label="Kategori" :value="\App\Services\QuizAnalytics::category($ngain['average']) ?? '–'" icon="flag" tone="hutan" />
        </div>
        <div class="table-scroll">
            <table>
                <thead><tr><th>Peserta</th><th>Pretest</th><th>Posttest</th><th>N-Gain</th><th>Kategori</th></tr></thead>
                <tbody>
                    @foreach ($ngain['rows'] as $row)
                        <tr>
                            <td class="font-semibold">{{ $row['user']->name }}</td>
                            <td>{{ $row['pre'] !== null ? angka($row['pre'], 1) : '–' }}</td>
                            <td>{{ $row['post'] !== null ? angka($row['post'], 1) : '–' }}</td>
                            <td class="font-bold">{{ $row['gain'] !== null ? angka($row['gain'], 2) : '–' }}</td>
                            <td>
                                @if ($row['category'])
                                    <flux:badge size="sm" :color="['Tinggi' => 'green', 'Sedang' => 'amber', 'Rendah' => 'red'][$row['category']]">{{ $row['category'] }}</flux:badge>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-2 text-xs text-hutan/60 dark:text-santan/60">N-Gain = (post − pre) / (100 − pre). Tinggi ≥ 0,7; sedang 0,3–0,7; rendah &lt; 0,3.</p>
    @endif

    {{-- Duplikat: soal sama, jadwal/jenis berbeda (mis. pretest → post test). --}}
    <flux:modal wire:model.self="showDuplicate" class="w-full max-w-lg">
        <form wire:submit="duplicate" class="space-y-4" data-test="duplicate-form">
            <div>
                <flux:heading size="lg">Duplikat quiz</flux:heading>
                <flux:text class="mt-1">{{ $questions->count() }} soal beserta poin dan pengaturannya disalin menjadi draf baru. Nilai peserta tidak ikut disalin.</flux:text>
            </div>
            <flux:select wire:model.live="dup.type" label="Jenis">
                @foreach ($types as $t)
                    <flux:select.option :value="$t->value">{{ $t->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="dup.title" label="Judul" />
            <flux:select wire:model="dup.learning_session_id" label="Tautkan ke sesi (opsional)">
                <flux:select.option value="">– Tidak ditautkan –</flux:select.option>
                @foreach ($sessionOptions as $s)
                    <flux:select.option :value="$s->id">{{ tanggal($s->date, 'j M') }} {{ substr((string) $s->start_time, 0, 5) }} · {{ \Illuminate\Support\Str::limit($s->topic, 40) }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input wire:model="dup.opens_at" type="datetime-local" label="Dibuka" />
                <flux:input wire:model="dup.closes_at" type="datetime-local" label="Ditutup" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Batal</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="document-duplicate">Buat salinan</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Pindah sesi / ganti jenis: boleh untuk quiz yang sudah dikerjakan; nilai ikut pindah. --}}
    <flux:modal wire:model.self="showRelocate" class="w-full max-w-lg">
        <form wire:submit="relocate" class="space-y-4" data-test="relocate-form">
            <div>
                <flux:heading size="lg">Pindah sesi atau ganti jenis</flux:heading>
                <flux:text class="mt-1">Soal dan jawaban peserta tidak berubah. {{ $gradedCount ? 'Nilai '.$gradedCount.' peserta ikut pindah ke sesi tujuan.' : 'Belum ada nilai peserta.' }}</flux:text>
            </div>
            <flux:select wire:model="relocation.learning_session_id" label="Sesi tujuan">
                <flux:select.option value="">– Tidak ditautkan –</flux:select.option>
                @foreach ($sessionOptions as $s)
                    <flux:select.option :value="$s->id">{{ tanggal($s->date, 'j M') }} {{ substr((string) $s->start_time, 0, 5) }} · {{ \Illuminate\Support\Str::limit($s->topic, 40) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="relocation.type" label="Jenis" description="Rekap N-Gain memasangkan pretest dan posttest terakhir di kelas.">
                @foreach ($types as $t)
                    <flux:select.option :value="$t->value">{{ $t->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="relocation.title" label="Judul" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Batal</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="arrows-right-left">Simpan</flux:button>
            </div>
        </form>
    </flux:modal>
    @unless ($locked)
        <flux:modal wire:model.self="showWrite" class="w-full max-w-xl">
            @if ($showWrite)
                <form wire:submit="saveWrite" class="space-y-4" data-test="quiz-write-form">
                    <div>
                        <flux:heading size="lg">Tulis soal baru</flux:heading>
                        <flux:text class="mt-1">Soal masuk ke quiz ini dan tersimpan di bank soal untuk dipakai lagi.</flux:text>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <flux:select wire:model.live="qform.type" label="Jenis" class="sm:col-span-2">
                            @foreach ($this::WRITE_TYPES as $writeType)
                                <flux:select.option :value="$writeType">{{ QuestionType::from($writeType)->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:input wire:model="qform.points" type="number" step="0.5" min="0.5" label="Poin" />
                    </div>
                    <flux:textarea wire:model="qform.body" label="Pertanyaan" rows="3" :placeholder="$isCjk ? 'Contoh: 你好吗？' : 'Tulis pertanyaan…'" />
                    @if ($isCjk)
                        <flux:input wire:model="qform.reading" :label="'Bacaan ('.($quiz->classroom->language->reading_label ?? 'opsional').')'" />
                    @endif

                    @switch($qform['type'])
                        @case('multiple_choice')
                            <fieldset class="space-y-2">
                                <legend class="mb-2 text-sm font-semibold">Opsi jawaban (pilih yang benar)</legend>
                                @foreach ($qform['options'] as $i => $option)
                                    <div class="flex items-center gap-2" wire:key="wopt-{{ $i }}">
                                        <input type="radio" wire:model="qform.correct_index" value="{{ $i }}" class="size-5 shrink-0 accent-woka" aria-label="Opsi {{ chr(65 + $i) }} benar">
                                        <div class="min-w-0 flex-1"><flux:input wire:model="qform.options.{{ $i }}.body" placeholder="Opsi {{ chr(65 + $i) }}" /></div>
                                        @if ($isCjk)
                                            <div class="w-24 shrink-0 sm:w-32"><flux:input wire:model="qform.options.{{ $i }}.reading" placeholder="Bacaan" /></div>
                                        @endif
                                        @if (count($qform['options']) > 2)
                                            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeWriteOption({{ $i }})" aria-label="Hapus opsi {{ chr(65 + $i) }}" />
                                        @endif
                                    </div>
                                @endforeach
                                @if (count($qform['options']) < 8)
                                    <flux:button size="sm" icon="plus" wire:click="addWriteOption">Opsi</flux:button>
                                @endif
                            </fieldset>
                            @break
                        @case('true_false')
                            <flux:radio.group wire:model="qform.correct_bool" label="Jawaban benar" variant="segmented">
                                <flux:radio value="1">Benar</flux:radio>
                                <flux:radio value="0">Salah</flux:radio>
                            </flux:radio.group>
                            @break
                        @case('short_answer')
                            <div class="space-y-2">
                                <p class="text-sm font-semibold">Jawaban yang diterima (huruf besar/kecil & tanda baca akhir diabaikan)</p>
                                @foreach ($qform['accepted_answers'] as $i => $accepted)
                                    <flux:input wire:model="qform.accepted_answers.{{ $i }}" wire:key="wacc-{{ $i }}" placeholder="Jawaban {{ $i + 1 }}" />
                                @endforeach
                                <flux:button size="sm" icon="plus" wire:click="addWriteAccepted">Jawaban lain</flux:button>
                            </div>
                            @break
                        @default
                            <flux:callout icon="information-circle" text="Soal esai dinilai pengajar lewat menu Perlu Dinilai." />
                    @endswitch
                    <flux:error name="qform.options" />

                    <flux:textarea wire:model="qform.explanation" label="Pembahasan (opsional, tampil setelah hasil dirilis)" rows="2" />

                    <flux:select wire:model="qform.bank" label="Simpan di bank soal">
                        @foreach ($writeBanks as $writeBank)
                            <flux:select.option :value="(string) $writeBank->id">{{ $writeBank->name }}</flux:select.option>
                        @endforeach
                        <flux:select.option value="new">Bank baru: {{ \Illuminate\Support\Str::limit($quiz->title, 60) }}</flux:select.option>
                    </flux:select>
                    <p class="text-xs text-hutan/60 dark:text-santan/60">
                        Soal menyimak, menjodohkan, nada, dan berbicara dibuat lewat <a href="{{ route('teach.questions.index') }}" wire:navigate class="font-semibold text-woka">Bank soal</a>.
                    </p>

                    <div class="flex flex-wrap justify-end gap-2">
                        <flux:modal.close><flux:button variant="ghost">Batal</flux:button></flux:modal.close>
                        <flux:button wire:click="saveWrite(true)" data-test="quiz-write-again">Simpan & tulis lagi</flux:button>
                        <flux:button type="submit" variant="primary" data-test="quiz-write-save">Simpan</flux:button>
                    </div>
                </form>
            @endif
        </flux:modal>
    @endunless
</div>
