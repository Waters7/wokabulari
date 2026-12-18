<?php

namespace App\Actions\Quizzes;

use App\Enums\LanguageAspect;
use App\Enums\QuestionType;
use App\Enums\QuizType;
use App\Enums\ReadingDisplay;
use App\Enums\ResultVisibility;
use App\Http\Requests\QuizRequest;
use App\Models\Classroom;
use App\Models\QuestionBank;
use App\Models\Quiz;
use App\Models\User;
use App\Support\Locale;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Buat quiz/pretest/posttest langsung dari templat Excel (lihat QuizImportTemplate).
 *
 * Lembar "Pengaturan" berisi judul, jenis, dan pengaturan quiz; lembar "Soal" berisi soal per baris.
 * Soal disimpan di bank soal baru bernama sama dengan judul quiz, lalu quiz dibuat sebagai draf.
 * Semua atau tidak sama sekali: satu baris salah membatalkan seluruh import.
 */
class ImportQuiz
{
    public function __construct(protected SaveQuestion $save, protected ManageQuiz $manage) {}

    /**
     * @param  array{learning_session_id?: int|string|null, opens_at?: string|null, closes_at?: string|null}  $options
     * @return array{quiz: ?Quiz, errors: list<string>, warnings: list<string>}
     */
    public function handle(Classroom $classroom, User $teacher, string $path, array $options = []): array
    {
        try {
            $book = IOFactory::load($path);
        } catch (Throwable) {
            return $this->fail([__('Berkas tidak bisa dibaca. Pakai templat .xlsx yang diunduh dari halaman Quiz & ujian.')]);
        }

        $settingsSheet = $this->sheet($book, 'pengaturan');
        $questionSheet = $this->sheet($book, 'soal');
        if (! $settingsSheet || ! $questionSheet) {
            return $this->fail([__('Lembar "Pengaturan" dan "Soal" tidak ditemukan. Pakai templat import quiz terbaru.')]);
        }

        [$settings, $errors] = $this->settings($settingsSheet);
        $rows = $this->questionRows($questionSheet);

        if ($rows->isEmpty()) {
            $errors[] = __('Lembar "Soal" belum berisi soal.');
        }

        if ($errors) {
            return $this->fail($errors);
        }

        DB::beginTransaction();

        try {
            $bank = QuestionBank::create([
                'teacher_id' => $teacher->id,
                'language_id' => $classroom->language_id,
                'name' => Str::limit($settings['title'], 250, ''),
                'level' => $classroom->level,
                'topic' => QuizType::from($settings['type'])->label(),
            ]);

            $attached = [];
            $warnings = [];

            foreach ($rows as $line => $row) {
                $label = __('Soal baris :line', ['line' => $line]);

                try {
                    $section = filled($row->get('bagian')) ? (string) $row->get('bagian') : null;
                    if ($section !== null && mb_strlen($section) > 50) {
                        throw new InvalidArgumentException(__('isi kolom bagian maks. 50 karakter.'));
                    }
                    if (filled($row->get('poin')) && (! is_numeric($row->get('poin')) || (float) $row->get('poin') < 0.5 || (float) $row->get('poin') > 100)) {
                        throw new InvalidArgumentException(__('poin harus angka 0,5 sampai 100.'));
                    }

                    $data = ImportQuestions::rowData($row);
                    $question = $this->save->handle($bank, $data, null, null, allowMissingMedia: true);
                    $attached[] = [$question->id, $section];

                    if ($data['type'] === QuestionType::Listening) {
                        $warnings[] = __(':label (menyimak) belum punya audio. Tambahkan dari bank soal ":bank" sebelum quiz diterbitkan.', ['label' => $label, 'bank' => $bank->name]);
                    }
                } catch (InvalidArgumentException $e) {
                    $errors[] = "{$label}: {$e->getMessage()}";
                }
            }

            if ($errors) {
                DB::rollBack();

                return $this->fail($errors);
            }

            $quiz = $this->manage->save($classroom, $teacher, $settings + [
                'learning_session_id' => $options['learning_session_id'] ?? null,
                'opens_at' => $options['opens_at'] ?? null,
                'closes_at' => $options['closes_at'] ?? null,
            ]);

            foreach ($attached as $index => [$questionId, $section]) {
                $quiz->questions()->attach($questionId, ['sort_order' => $index + 1, 'section' => $section]);
            }

            DB::commit();
        } catch (InvalidArgumentException $e) {
            DB::rollBack();

            return $this->fail([$e->getMessage()]);
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return ['quiz' => $quiz, 'errors' => [], 'warnings' => $warnings];
    }

    /**
     * Baca lembar Pengaturan (kolom pengaturan | isi) menjadi data ManageQuiz::save.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    protected function settings(Worksheet $sheet): array
    {
        $values = collect($sheet->toArray(null, true, false, false))
            ->filter(fn ($row) => filled($row[0] ?? null))
            ->mapWithKeys(fn ($row) => [Str::slug((string) $row[0], '_') => is_string($row[1] ?? null) ? trim($row[1]) : ($row[1] ?? null)]);

        $errors = [];
        $type = $this->choice($values->get('jenis'), [
            QuizType::Quiz->value => ['quiz', 'kuis'],
            QuizType::Pretest->value => ['pretest', 'pre test', 'pre-test'],
            QuizType::Posttest->value => ['posttest', 'post test', 'post-test'],
            QuizType::Tryout->value => ['tryout', 'try out', 'try-out'],
        ]);
        if (! $type) {
            $errors[] = __('Pengaturan "jenis" harus diisi quiz, pretest, posttest, atau tryout.');
            $type = QuizType::Quiz->value;
        }
        $examType = in_array($type, [QuizType::Pretest->value, QuizType::Posttest->value], true);

        $aspect = filled($values->get('aspek'))
            ? $this->choice($values->get('aspek'), Locale::document(fn () => collect(LanguageAspect::cases())->mapWithKeys(fn (LanguageAspect $a) => [$a->value => [strtolower($a->label()), $a->value]])->all()))
            : LanguageAspect::Vocabulary->value;
        if (! $aspect) {
            $errors[] = __('Pengaturan "aspek" tidak dikenal. Pilih menyimak, berbicara, membaca, menulis, kosakata, tata bahasa, sikap, atau partisipasi.');
        }

        $visibility = filled($values->get('hasil_ditampilkan'))
            ? $this->choice($values->get('hasil_ditampilkan'), [
                ResultVisibility::Immediately->value => ['langsung', 'langsung setelah dikumpulkan'],
                ResultVisibility::AfterClose->value => ['setelah ditutup', 'setelah quiz ditutup'],
                ResultVisibility::Manual->value => ['manual', 'dirilis manual', 'dirilis manual oleh pengajar'],
            ])
            : ($examType ? ResultVisibility::AfterClose->value : ResultVisibility::Immediately->value);
        if (! $visibility) {
            $errors[] = __('Pengaturan "hasil_ditampilkan" harus diisi langsung, setelah ditutup, atau manual.');
        }

        $data = [
            'type' => $type,
            'title' => (string) $values->get('judul', ''),
            'instructions' => filled($values->get('petunjuk')) ? (string) $values->get('petunjuk') : null,
            'aspect' => $aspect ?: LanguageAspect::Vocabulary->value,
            'duration_minutes' => $values->get('durasi_menit') ?: ($type === QuizType::Tryout->value ? 40 : 30),
            'max_attempts' => $values->get('jumlah_percobaan') ?: 1,
            'passing_score' => filled($values->get('nilai_lulus')) ? $values->get('nilai_lulus') : 70,
            'shuffle_questions' => $this->flag($values->get('acak_soal'), true),
            'shuffle_options' => $this->flag($values->get('acak_opsi'), true),
            'result_visibility' => $visibility ?: ResultVisibility::AfterClose->value,
            'reading_display' => $type === QuizType::Tryout->value ? ReadingDisplay::Hidden->value : ReadingDisplay::Ruby->value,
            'score_scale' => $type === QuizType::Tryout->value ? 200 : 100,
        ];

        $rules = Arr::only(QuizRequest::rulesFor(), ['type', 'title', 'instructions', 'aspect', 'duration_minutes', 'max_attempts', 'passing_score', 'shuffle_questions', 'shuffle_options', 'result_visibility', 'reading_display', 'score_scale']);
        $validator = Validator::make($data, $rules, [], [
            'title' => 'judul', 'instructions' => 'petunjuk', 'duration_minutes' => 'durasi_menit',
            'max_attempts' => 'jumlah_percobaan', 'passing_score' => 'nilai_lulus',
        ]);
        foreach ($validator->errors()->all() as $message) {
            $errors[] = __('Pengaturan: :message', ['message' => $message]);
        }

        return [$data, array_values(array_unique($errors))];
    }

    /**
     * Baris lembar Soal yang kolom soalnya terisi, dikunci dengan nomor baris Excel.
     *
     * @return Collection<int, Collection<string, mixed>>
     */
    protected function questionRows(Worksheet $sheet): Collection
    {
        $raw = $sheet->toArray(null, true, false, false);
        $headings = array_map(fn ($h) => Str::slug((string) $h, '_'), $raw[0] ?? []);
        $rows = collect();

        foreach (array_slice($raw, 1) as $index => $values) {
            $row = ImportQuestions::normalizeRow(array_combine($headings, array_pad(array_slice($values, 0, count($headings)), count($headings), null)));
            if (filled($row->get('soal'))) {
                $rows->put($index + 2, $row);
            }
        }

        return $rows;
    }

    protected function sheet(Spreadsheet $book, string $name): ?Worksheet
    {
        foreach ($book->getWorksheetIterator() as $sheet) {
            if (Str::lower(trim($sheet->getTitle())) === $name) {
                return $sheet;
            }
        }

        return null;
    }

    /**
     * @param  array<string, list<string>>  $aliases
     */
    protected function choice(mixed $value, array $aliases): ?string
    {
        $value = Str::lower(trim((string) $value));

        foreach ($aliases as $key => $words) {
            if ($value === $key || in_array($value, $words, true)) {
                return $key;
            }
        }

        return null;
    }

    protected function flag(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $value = Str::lower(trim((string) $value));

        return match (true) {
            in_array($value, ['ya', 'y', 'yes', 'true', '1', 'benar'], true) => true,
            in_array($value, ['tidak', 't', 'no', 'false', '0', 'salah'], true) => false,
            default => $default,
        };
    }

    /**
     * @param  list<string>  $errors
     * @return array{quiz: null, errors: list<string>, warnings: list<string>}
     */
    protected function fail(array $errors): array
    {
        return ['quiz' => null, 'errors' => $errors, 'warnings' => []];
    }
}
