<?php

namespace App\Actions\System;

use App\Models\Badge;
use Illuminate\Support\Facades\DB;

/**
 * Mengganti teks dialek Manado buatan sistem yang terlanjur tersimpan di basis data
 * (nama lencana, isi notifikasi, pertanyaan survei) dengan bahasa Indonesia baku. Aman dijalankan ulang.
 */
class ReplaceDialectText
{
    /** Nama lencana bawaan: slug => [lama, baru]. Nama yang sudah diubah admin tidak disentuh. */
    public const BADGES = [
        'nyanda-absen-7-hari' => ['Nyanda Absen 7 Hari', 'Hadir 7 Hari Beruntun'],
        'pande-speaking' => ['Pande Speaking', 'Mahir Berbicara'],
        'si-paling-rajin-isi-rating' => ['Si Paling Rajin Isi Rating', 'Rajin Mengisi Rating'],
    ];

    /** Kalimat notifikasi versi lama => kalimat sekarang. */
    private const PHRASES = [
        'Ayo jo, kumpul sebelum tenggat!' => 'Ayo kumpulkan sebelum tenggat!',
        'Jawaban ngana anonim.' => 'Jawaban bersifat anonim.',
        'Ngana so mencapai level' => 'Kamu sudah mencapai level',
        'Cuma 1 menit, bantu torang jadi lebih bae!' => 'Hanya 1 menit, bantu kami menjadi lebih baik!',
        'Cek catatannya, neh.' => 'Cek catatannya.',
    ];

    /** @return array{badges: int, notifications: int, evaluations: int, questions: int} */
    public function handle(): array
    {
        return DB::transaction(fn () => [
            'badges' => $this->badges(),
            'notifications' => $this->rewrite('notifications', ['data'], json: true),
            'evaluations' => $this->rewrite('program_evaluations', ['title', 'description']),
            'questions' => $this->rewrite('evaluation_questions', ['body']),
        ]);
    }

    public function clean(string $text): string
    {
        $text = strtr($text, self::PHRASES + array_column(self::BADGES, 1, 0));

        return (string) preg_replace(['/\bNgana\b/u', '/\bngana\b/u'], ['Kamu', 'kamu'], $text);
    }

    private function badges(): int
    {
        $changed = 0;

        foreach (self::BADGES as $slug => [$old, $new]) {
            $changed += Badge::query()->where('slug', $slug)->where('name', $old)->update(['name' => $new]);
        }

        return $changed;
    }

    /** @param  list<string>  $columns */
    private function rewrite(string $table, array $columns, bool $json = false): int
    {
        $changed = 0;

        DB::table($table)->select(['id', ...$columns])->orderBy('id')->chunkById(500, function ($rows) use ($table, $columns, $json, &$changed) {
            foreach ($rows as $row) {
                $updates = [];

                foreach ($columns as $column) {
                    $value = $row->{$column};

                    if (! is_string($value)) {
                        continue;
                    }

                    $clean = $json ? $this->cleanJson($value) : $this->clean($value);

                    if ($clean !== $value) {
                        $updates[$column] = $clean;
                    }
                }

                if ($updates) {
                    DB::table($table)->where('id', $row->id)->update($updates);
                    $changed++;
                }
            }
        });

        return $changed;
    }

    private function cleanJson(string $json): string
    {
        $data = json_decode($json, true);

        if (! is_array($data)) {
            return $json;
        }

        $clean = $data;
        array_walk_recursive($clean, function (&$value) {
            $value = is_string($value) ? $this->clean($value) : $value;
        });

        return $clean === $data ? $json : json_encode($clean, JSON_THROW_ON_ERROR);
    }
}
