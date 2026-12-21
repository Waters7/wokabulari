<?php

use App\Models\User;
use App\Support\ScriptTranslations;
use Illuminate\Support\Facades\File;

test('setiap pesan skrip punya terjemahan Inggris dan masih dipakai di resources/js', function () {
    $en = json_decode(file_get_contents(lang_path('en.json')), true);
    $scripts = collect(File::allFiles(resource_path('js')))->map(fn ($file) => $file->getContents())->join("\n");

    foreach (ScriptTranslations::KEYS as $key) {
        expect($en)->toHaveKey($key)
            ->and($en[$key])->not->toBe($key)
            ->and($scripts)->toContain("'".$key."'");
    }
});

test('halaman berbahasa Inggris menyisipkan kamus pesan skrip, bahasa Indonesia tidak', function () {
    $english = User::factory()->programAdmin()->create(['locale' => 'en']);
    $indonesian = User::factory()->programAdmin()->create(['locale' => 'id']);

    $this->actingAs($english)->get(route('appearance.edit'))
        ->assertOk()
        ->assertSee('id="js-i18n"', false)
        ->assertSee('Blink slowly')
        ->assertSee('Taking sample :current of :total');

    $this->actingAs($indonesian)->get(route('appearance.edit'))
        ->assertOk()
        ->assertDontSee('id="js-i18n"', false);
});
