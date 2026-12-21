<?php

namespace App\Services\Evaluations;

use App\Enums\EvaluationQuestionType;
use App\Models\Batch;
use App\Models\ProgramEvaluation;

/**
 * Hasil survei sebagai laporan unduhan (Excel/PDF) dalam bentuk yang sama dengan Pusat Laporan.
 *
 * Anonimitas: tidak ada baris per responden. Jawaban terbuka disusun per pertanyaan dan diurutkan
 * menurut abjad, sehingga jawaban satu orang tidak bisa dirangkai antarpertanyaan lewat urutannya.
 *
 * @phpstan-import-type QuestionResult from EvaluationResults
 *
 * @phpstan-type Sheet array{title: string, headings: list<string>, rows: list<list<mixed>>, decimals?: array<int, int>, empty?: string}
 */
class EvaluationReport
{
    public function __construct(protected EvaluationResults $results) {}

    /**
     * @return array{title: string, period: string, summary: list<array{label: string, value: string}>, sheets: list<Sheet>}
     */
    public function build(ProgramEvaluation $evaluation): array
    {
        $evaluation->loadMissing(['batches', 'questions']);
        $summary = $this->results->summary($evaluation);

        $overview = [
            ['label' => 'Partisipasi', 'value' => $summary['responded'].' dari '.$summary['target'].($summary['rate'] !== null ? ' ('.angka($summary['rate'], 1).'%)' : '')],
            ['label' => 'Indeks kepuasan (0–100)', 'value' => $summary['index'] === null ? '–' : angka($summary['index'], 1).' · '.EvaluationResults::indexCategory($summary['index'])[0]],
        ];
        foreach ($summary['roles'] as $role => $row) {
            $overview[] = ['label' => $role === ProgramEvaluation::ROLE_PARTICIPANT ? 'Peserta mengisi' : 'Pengajar mengisi', 'value' => $row['responded'].' dari '.$row['target']];
        }
        $overview[] = ['label' => 'Identitas responden', 'value' => $evaluation->is_anonymous ? 'Anonim' : 'Tercatat'];

        return [
            'title' => 'Hasil Survei: '.$evaluation->title,
            'period' => tanggal($evaluation->opens_at ?? $evaluation->published_at ?? $evaluation->created_at).' s.d. '.tanggal_jam($evaluation->closes_at).' WITA',
            'summary' => $overview,
            'sheets' => array_values(array_filter([
                $this->aspectSheet($summary['aspects']),
                $this->likertSheet($summary['questions']),
                $this->choiceSheet($summary['questions']),
                $this->textSheet($summary['questions'], $evaluation->is_anonymous),
            ])),
        ];
    }

    /**
     * Keterangan cakupan di kepala dokumen: kategori dan angkatan sasaran.
     *
     * @return list<string>
     */
    public function scope(ProgramEvaluation $evaluation): array
    {
        $batches = $evaluation->batches->map(fn (Batch $batch): string => $batch->name)->values()->all();

        return [$evaluation->category->label(), ...$batches];
    }

    /**
     * @param  list<array{aspect: string, average: float, index: float, count: int}>  $aspects
     * @return Sheet|null
     */
    protected function aspectSheet(array $aspects): ?array
    {
        if ($aspects === []) {
            return null;
        }

        return [
            'title' => 'Per aspek (terendah dulu)',
            'headings' => ['No', 'Aspek', 'Jumlah penilaian', 'Rata-rata (1–5)', 'Indeks (0–100)', 'Kategori'],
            'decimals' => [3 => 2, 4 => 1],
            'rows' => array_map(fn (array $aspect, int $i) => [
                $i + 1,
                $aspect['aspect'],
                $aspect['count'],
                $aspect['average'],
                $aspect['index'],
                EvaluationResults::indexCategory($aspect['index'])[0],
            ], $aspects, array_keys($aspects)),
        ];
    }

    /**
     * @param  array<int, QuestionResult>  $questions
     * @return Sheet|null
     */
    protected function likertSheet(array $questions): ?array
    {
        $rows = [];
        foreach ($this->ofType($questions, EvaluationQuestionType::Likert) as $number => $row) {
            $question = $row['question'];
            $rows[] = [
                $number,
                $question->aspect ?: 'Umum',
                $question->body,
                $question->audience->label(),
                $row['count'],
                $row['average'] ?? null,
                $row['index'] ?? null,
                ...array_values($row['distribution'] ?? []),
            ];
        }

        if ($rows === []) {
            return null;
        }

        $labels = EvaluationQuestionType::likertLabels();

        return [
            'title' => 'Skala penilaian',
            'headings' => ['#', 'Aspek', 'Pertanyaan', 'Untuk', 'Jawaban', 'Rata-rata (1–5)', 'Indeks (0–100)', ...array_map(fn (int $score) => $score.' '.$labels[$score], range(1, 5))],
            'decimals' => [5 => 2, 6 => 1],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<int, QuestionResult>  $questions
     * @return Sheet|null
     */
    protected function choiceSheet(array $questions): ?array
    {
        $rows = [];
        $hasQuestion = false;
        foreach ($this->ofType($questions, EvaluationQuestionType::Choice) as $number => $row) {
            $hasQuestion = true;
            foreach ($row['choices'] ?? [] as $option => $count) {
                $rows[] = [$number, $row['question']->body, (string) $option, $count, $row['count'] > 0 ? round($count / $row['count'] * 100, 1) : null];
            }
        }

        return $hasQuestion ? [
            'title' => 'Pilihan ganda',
            'headings' => ['#', 'Pertanyaan', 'Pilihan', 'Jumlah', 'Persentase (%)'],
            'decimals' => [4 => 1],
            'rows' => $rows,
        ] : null;
    }

    /**
     * @param  array<int, QuestionResult>  $questions
     * @return Sheet|null
     */
    protected function textSheet(array $questions, bool $anonymous): ?array
    {
        $rows = [];
        $hasQuestion = false;
        foreach ($this->ofType($questions, EvaluationQuestionType::Text) as $number => $row) {
            $hasQuestion = true;
            $question = $row['question'];
            $texts = collect($row['texts'] ?? [])->sortBy(fn (array $text) => mb_strtolower(trim((string) $text['text'])))->values();

            foreach ($texts as $text) {
                $rows[] = [$number, $question->aspect ?: 'Umum', $question->body, $text['text'], ...($anonymous ? [] : [$text['author'] ?? '–'])];
            }
        }

        return $hasQuestion ? [
            'title' => 'Jawaban terbuka',
            'headings' => ['#', 'Aspek', 'Pertanyaan', 'Jawaban', ...($anonymous ? [] : ['Penulis'])],
            'rows' => $rows,
            'empty' => 'Belum ada jawaban terbuka.',
        ] : null;
    }

    /**
     * Pertanyaan satu jenis, berkunci nomor urutnya di survei (sama dengan "#" di halaman hasil).
     *
     * @param  array<int, QuestionResult>  $questions
     * @return array<int, QuestionResult>
     */
    protected function ofType(array $questions, EvaluationQuestionType $type): array
    {
        $matches = [];
        foreach ($questions as $i => $row) {
            if ($row['question']->type === $type) {
                $matches[$i + 1] = $row;
            }
        }

        return $matches;
    }
}
