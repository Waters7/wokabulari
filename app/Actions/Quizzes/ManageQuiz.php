<?php

namespace App\Actions\Quizzes;

use App\Actions\Assessments\SyncSourceComponent;
use App\Enums\AttemptStatus;
use App\Enums\ComponentSource;
use App\Enums\QuizStatus;
use App\Enums\QuizType;
use App\Models\Classroom;
use App\Models\LearningSession;
use App\Models\Quiz;
use App\Models\SessionAssessmentComponent;
use App\Models\SessionScore;
use App\Models\User;
use App\Notifications\QuizPublishedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Buat/ubah quiz, susun soal dari bank, terbitkan, tutup, rilis hasil, duplikat, dan pindah sesi/jenis.
 */
class ManageQuiz
{
    public function __construct(protected SyncSourceComponent $components) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(Classroom $classroom, User $teacher, array $data, ?Quiz $quiz = null): Quiz
    {
        $session = filled($data['learning_session_id'] ?? null) ? LearningSession::find($data['learning_session_id']) : null;

        if ($session && $session->classroom_id !== $classroom->id) {
            throw new InvalidArgumentException(__('Sesi tidak berada di kelas yang sama.'));
        }

        if ($quiz?->exists && $quiz->classroom_id !== $classroom->id && $quiz->attempts()->exists()) {
            throw new InvalidArgumentException(__('Kelas tidak bisa diganti karena quiz sudah dikerjakan peserta.'));
        }

        $quiz ??= new Quiz(['status' => QuizStatus::Draft, 'teacher_id' => $teacher->id]);

        $quiz->fill([
            'classroom_id' => $classroom->id,
            'learning_session_id' => $session?->id,
            'type' => $data['type'],
            'title' => $data['title'],
            'instructions' => $data['instructions'] ?? null,
            'aspect' => $data['aspect'],
            'opens_at' => $data['opens_at'] ?: null,
            'closes_at' => $data['closes_at'] ?: null,
            'duration_minutes' => (int) $data['duration_minutes'],
            'max_attempts' => (int) $data['max_attempts'],
            'passing_score' => (float) $data['passing_score'],
            'shuffle_questions' => (bool) ($data['shuffle_questions'] ?? false),
            'shuffle_options' => (bool) ($data['shuffle_options'] ?? false),
            'result_visibility' => $data['result_visibility'],
            'reading_display' => $data['reading_display'],
            'score_scale' => (int) ($data['score_scale'] ?? 100),
        ])->save();

        $this->syncSessionComponent($quiz);

        return $quiz;
    }

    /**
     * Pindahkan quiz (termasuk yang sudah dikerjakan) ke sesi lain di kelas yang sama dan/atau ganti jenisnya.
     * Nilai peserta di komponen sesi ikut pindah; rekap N-Gain mengikuti jenis yang baru.
     */
    public function relocate(Quiz $quiz, ?LearningSession $session, QuizType $type, string $title): Quiz
    {
        if ($session && $session->classroom_id !== $quiz->classroom_id) {
            throw new InvalidArgumentException(__('Sesi tujuan harus di kelas yang sama.'));
        }

        DB::transaction(function () use ($quiz, $session, $type, $title) {
            $quiz->update(['learning_session_id' => $session?->id, 'type' => $type, 'title' => $title]);
            $this->syncSessionComponent($quiz);
        });

        return $quiz->refresh();
    }

    /**
     * Salin quiz beserta soal, poin, dan bagiannya menjadi draf baru (mis. pretest → post test di jam lain).
     * Pengerjaan peserta tidak ikut disalin.
     *
     * @param  array{type: string, title: string, learning_session_id?: int|string|null, opens_at?: string|null, closes_at?: string|null}  $data
     */
    public function duplicate(Quiz $source, User $teacher, array $data): Quiz
    {
        return DB::transaction(function () use ($source, $teacher, $data) {
            $copy = $this->save(Classroom::query()->findOrFail($source->classroom_id), $teacher, [
                'learning_session_id' => $data['learning_session_id'] ?? null,
                'type' => $data['type'],
                'title' => $data['title'],
                'instructions' => $source->instructions,
                'aspect' => $source->aspect,
                'opens_at' => $data['opens_at'] ?? null,
                'closes_at' => $data['closes_at'] ?? null,
                'duration_minutes' => $source->duration_minutes,
                'max_attempts' => $source->max_attempts,
                'passing_score' => $source->passing_score,
                'shuffle_questions' => $source->shuffle_questions,
                'shuffle_options' => $source->shuffle_options,
                'result_visibility' => $source->result_visibility,
                'reading_display' => $source->reading_display,
                'score_scale' => $source->score_scale,
            ]);

            // Salin baris pivot apa adanya: urutan, poin khusus quiz, dan bagian.
            $rows = DB::table('quiz_question')->where('quiz_id', $source->id)->orderBy('sort_order')->get(['question_id', 'sort_order', 'points', 'section']);
            foreach ($rows as $row) {
                $copy->questions()->attach($row->question_id, ['sort_order' => $row->sort_order, 'points' => $row->points, 'section' => $row->section]);
            }

            return $copy;
        });
    }

    /**
     * Samakan komponen nilai otomatis quiz dengan sesinya: pindah bersama quiz, ikut ganti nama,
     * dan berisi nilai terbaik tiap peserta. Quiz tanpa sesi tidak punya komponen.
     */
    public function syncSessionComponent(Quiz $quiz): void
    {
        $existing = SessionAssessmentComponent::query()->where('source', ComponentSource::Quiz)->where('source_id', $quiz->id)->get();
        $session = $quiz->learning_session_id ? LearningSession::find($quiz->learning_session_id) : null;

        if (! $session) {
            $existing->each->delete();

            return;
        }

        $best = $quiz->attempts()->where('status', AttemptStatus::Graded)
            ->selectRaw('user_id, max(percentage) as best')->groupBy('user_id')->pluck('best', 'user_id');

        if ($existing->isEmpty() && $best->isEmpty()) {
            return;
        }

        // Pertahankan satu komponen (bobotnya mungkin sudah disesuaikan pengajar) lalu pindahkan ke sesi quiz.
        $keep = $existing->firstWhere('learning_session_id', $session->id) ?? $existing->first();
        $existing->reject(fn ($c) => $keep && $c->is($keep))->each->delete();
        $keep?->update(['learning_session_id' => $session->id]);

        $component = $this->components->ensure($session, ComponentSource::Quiz, $quiz->id, 'Quiz: '.Str::limit($quiz->title, 60), $quiz->aspect);

        SessionScore::query()->where('session_assessment_component_id', $component->id)->whereNotIn('user_id', $best->keys())->delete();
        foreach ($best as $userId => $percentage) {
            $this->components->setScore($component, (int) $userId, $percentage !== null ? (float) $percentage : null);
        }
    }

    /**
     * @param  list<int>  $questionIds
     */
    public function addQuestions(Quiz $quiz, array $questionIds, ?string $section = null): int
    {
        $this->ensureEditable($quiz);
        $next = (int) $quiz->questions()->max('quiz_question.sort_order') + 1;
        $existing = $quiz->questions()->pluck('questions.id')->all();
        $added = 0;

        foreach (array_diff(array_map('intval', $questionIds), $existing) as $id) {
            $quiz->questions()->attach($id, ['sort_order' => $next++, 'section' => $section ?: null]);
            $added++;
        }

        return $added;
    }

    public function removeQuestion(Quiz $quiz, int $questionId): void
    {
        $this->ensureEditable($quiz);
        $quiz->questions()->detach($questionId);
    }

    public function move(Quiz $quiz, int $questionId, int $direction): void
    {
        $this->ensureEditable($quiz);
        $ids = $quiz->questions()->pluck('questions.id')->values();
        $index = $ids->search($questionId);
        $target = $index + $direction;

        if ($index === false || $target < 0 || $target >= $ids->count()) {
            return;
        }

        $swapped = $ids->all();
        [$swapped[$index], $swapped[$target]] = [$swapped[$target], $swapped[$index]];

        foreach ($swapped as $order => $id) {
            $quiz->questions()->updateExistingPivot($id, ['sort_order' => $order + 1]);
        }
    }

    public function updatePivot(Quiz $quiz, int $questionId, ?float $points, ?string $section): void
    {
        $this->ensureEditable($quiz);
        $quiz->questions()->updateExistingPivot($questionId, ['points' => $points, 'section' => $section ?: null]);
    }

    /**
     * Bagi rata total poin ke semua soal: tiap jawaban benar bernilai sama dan jumlahnya tepat = total
     * (sisa pembulatan sen dibagikan ke soal-soal awal).
     *
     * @return float|null poin per soal (pembulatan ke bawah), null bila belum ada soal
     */
    public function distributePoints(Quiz $quiz, float $total): ?float
    {
        $this->ensureEditable($quiz);
        $ids = $quiz->questions()->pluck('questions.id')->values();

        if ($ids->isEmpty()) {
            return null;
        }

        $cents = (int) round($total * 100);
        [$base, $extra] = [intdiv($cents, $ids->count()), $cents % $ids->count()];

        if ($base < 1) {
            throw new InvalidArgumentException(__('Total poin terlalu kecil untuk :count soal.', ['count' => $ids->count()]));
        }

        DB::transaction(function () use ($quiz, $ids, $base, $extra) {
            foreach ($ids as $i => $id) {
                $quiz->questions()->updateExistingPivot($id, ['points' => ($base + ($i < $extra ? 1 : 0)) / 100]);
            }
        });

        return $base / 100;
    }

    /**
     * Poin per jenis soal (mis. pilihan ganda 2, menjodohkan 10). Jenis yang dikosongkan tidak diubah.
     *
     * @param  array<string, mixed>  $pointsByType  nilai jenis soal => poin
     * @return int jumlah soal yang diubah
     */
    public function setPointsByType(Quiz $quiz, array $pointsByType): int
    {
        $this->ensureEditable($quiz);
        $changed = 0;

        DB::transaction(function () use ($quiz, $pointsByType, &$changed) {
            foreach ($quiz->questions()->get() as $question) {
                $points = $pointsByType[$question->type->value] ?? null;
                if (! is_numeric($points)) {
                    continue;
                }

                $quiz->questions()->updateExistingPivot($question->id, ['points' => round((float) $points, 2)]);
                $changed++;
            }
        });

        return $changed;
    }

    /** Kembalikan semua poin ke nilai di bank soal. */
    public function resetPoints(Quiz $quiz): void
    {
        $this->ensureEditable($quiz);
        $quiz->questions()->newPivotQuery()->update(['points' => null]);
    }

    public function publish(Quiz $quiz): void
    {
        if (! $quiz->questions()->exists()) {
            throw new InvalidArgumentException(__('Tambahkan soal sebelum menerbitkan quiz.'));
        }

        $quiz->update(['status' => QuizStatus::Published]);
        Notification::send($quiz->classroom->participants()->active()->get(), new QuizPublishedNotification($quiz));
    }

    public function close(Quiz $quiz): void
    {
        $quiz->update(['status' => QuizStatus::Closed]);
    }

    public function releaseResults(Quiz $quiz): void
    {
        $quiz->update(['results_released_at' => now()]);
    }

    /**
     * Hapus quiz yang belum dikerjakan siapa pun (mis. tidak jadi terbit). Soal tetap ada di bank soal.
     */
    public function delete(Quiz $quiz): void
    {
        if ($quiz->attempts()->exists()) {
            throw new InvalidArgumentException(__('Quiz sudah dikerjakan peserta sehingga tidak bisa dihapus. Tutup quiz bila tidak dipakai lagi.'));
        }

        $quiz->delete();
    }

    /** Soal tidak boleh diubah setelah ada peserta yang mengerjakan. */
    protected function ensureEditable(Quiz $quiz): void
    {
        if ($quiz->attempts()->exists()) {
            throw new InvalidArgumentException(__('Soal tidak bisa diubah karena quiz sudah dikerjakan peserta.'));
        }
    }
}
