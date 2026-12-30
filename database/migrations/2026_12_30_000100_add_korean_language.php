<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kelas bahasa Korea untuk instalasi yang sudah berjalan: baris bahasa dan bank kosakata awalnya.
 * Instalasi baru memakai ProductionSeeder dan VocabularySeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('languages')->exists()) {
            return;
        }

        $now = now();
        // Bahasa Korea yang sudah dibuat admin tidak ditimpa.
        $languageId = DB::table('languages')->where('code', 'ko')->value('id')
            ?? DB::table('languages')->insertGetId([
                'code' => 'ko', 'name' => 'Korea', 'exam_format' => 'TOPIK/EPS-TOPIK', 'reading_label' => 'Romanisasi',
                'created_at' => $now, 'updated_at' => $now,
            ]);

        if (DB::table('vocabulary_words')->where('language_id', $languageId)->exists()) {
            return;
        }

        $words = [];
        foreach (require database_path('vocabulary/ko.php') as $i => [$word, $reading, $meaning, $topic]) {
            $words[] = [
                'language_id' => $languageId, 'word' => $word, 'reading' => $reading, 'meaning' => $meaning, 'topic' => $topic,
                'sort_order' => $i + 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('vocabulary_words')->insert($words);
    }

    /** Tidak menghapus apa pun: bahasa dan kosakata bisa sudah dipakai kelas. */
    public function down(): void {}
};
