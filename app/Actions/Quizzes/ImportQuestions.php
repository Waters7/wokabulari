<?php

namespace App\Actions\Quizzes;

use App\Enums\QuestionType;
use App\Models\QuestionBank;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Import soal dari Excel. Kolom: tipe, soal, bacaan, opsi_a..opsi_e, jawaban, poin, pembahasan.
 *
 * Kolom "jawaban": huruf opsi (pilihan ganda/menyimak), benar/salah, nada 1–4,
 * jawaban isian dipisah "|", atau pasangan menjodohkan "kiri=kanan|kiri=kanan".
 * Soal menyimak/berbicara dapat diimport tanpa audio, lalu audionya ditambahkan dari halaman bank soal.
 */
class ImportQuestions
{
    public function __construct(protected SaveQuestion $save) {}

    /**
     * @param  iterable<array<string, mixed>|Collection<string, mixed>>  $rows
     * @return array{created: int, errors: list<string>}
     */
    public function handle(QuestionBank $bank, iterable $rows): array
    {
        $created = 0;
        $errors = [];
        $line = 1;

        foreach ($rows as $row) {
            $line++;
            $row = self::normalizeRow($row);

            if (blank($row->get('soal'))) {
                continue;
            }

            try {
                $this->save->handle($bank, self::rowData($row), null, null, allowMissingMedia: true);
                $created++;
            } catch (InvalidArgumentException $e) {
                $errors[] = "Baris {$line}: {$e->getMessage()}";
            }
        }

        return ['created' => $created, 'errors' => $errors];
    }

    /**
     * Kunci kolom dijadikan slug (mis. "Opsi A" → opsi_a) dan teks dirapikan.
     *
     * @param  array<array-key, mixed>|Collection<array-key, mixed>  $row
     * @return Collection<string, mixed>
     */
    public static function normalizeRow(array|Collection $row): Collection
    {
        return collect($row instanceof Collection ? $row->all() : $row)
            ->mapWithKeys(fn ($v, $k) => [Str::slug((string) $k, '_') => is_string($v) ? trim($v) : $v]);
    }

    /**
     * Ubah satu baris templat menjadi data SaveQuestion.
     *
     * @param  Collection<string, mixed>  $row
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException bila tipe soal tidak dikenal
     */
    public static function rowData(Collection $row): array
    {
        $type = QuestionType::fromImport((string) ($row->get('tipe') ?: 'pg'));
        if (! $type) {
            throw new InvalidArgumentException(__('tipe soal ":row" tidak dikenal.', ['row' => $row->get('tipe')]));
        }

        $answer = trim((string) $row->get('jawaban', ''));
        $letters = ['a', 'b', 'c', 'd', 'e'];
        // "B", "b.", atau "b)" dianggap huruf b.
        $letter = strtolower(rtrim($answer, '.) '));

        $data = [
            'type' => $type,
            'body' => (string) $row->get('soal'),
            'reading' => filled($row->get('bacaan')) ? (string) $row->get('bacaan') : null,
            'points' => is_numeric($row->get('poin')) ? (float) $row->get('poin') : 1,
            'explanation' => filled($row->get('pembahasan')) ? (string) $row->get('pembahasan') : null,
        ];

        return $data + match ($type) {
            QuestionType::MultipleChoice, QuestionType::Listening => [
                'options' => collect($letters)
                    ->filter(fn ($l) => filled($row->get('opsi_'.$l)))
                    ->map(fn ($l) => ['body' => (string) $row->get('opsi_'.$l), 'is_correct' => $letter === $l])
                    ->values()->all(),
            ],
            QuestionType::TrueFalse => ['correct_bool' => in_array(strtolower($answer), ['benar', 'b', 'true', '1', 'ya'], true)],
            QuestionType::Tone => ['correct_tone' => (int) $answer],
            QuestionType::ShortAnswer => ['accepted_answers' => explode('|', $answer)],
            QuestionType::Matching => ['options' => collect(explode('|', $answer))
                ->map(fn ($pair) => array_map('trim', explode('=', $pair, 2)))
                ->filter(fn ($pair) => count($pair) === 2)
                ->map(fn ($pair) => ['body' => $pair[0], 'match_key' => $pair[1]])
                ->values()->all()],
            default => [],
        };
    }
}
