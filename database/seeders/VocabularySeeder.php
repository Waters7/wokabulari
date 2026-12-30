<?php

namespace Database\Seeders;

use App\Models\Language;
use App\Models\VocabularyWord;
use Illuminate\Database\Seeder;

/**
 * Bank kosakata awal (Mandarin dan Korea). Aman dijalankan ulang: kata yang sudah ada tidak ditimpa.
 */
class VocabularySeeder extends Seeder
{
    public function run(): void
    {
        foreach (Language::query()->whereIn('code', ['zh', 'ko'])->orderBy('id')->get() as $language) {
            foreach (require database_path("vocabulary/{$language->code}.php") as $i => [$word, $reading, $meaning, $topic]) {
                VocabularyWord::query()->firstOrCreate(
                    ['language_id' => $language->id, 'word' => $word, 'meaning' => $meaning],
                    ['reading' => $reading, 'topic' => $topic, 'sort_order' => $i + 1, 'is_active' => true],
                );
            }
        }
    }
}
