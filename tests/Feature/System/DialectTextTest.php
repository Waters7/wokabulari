<?php

use App\Actions\System\ReplaceDialectText;
use App\Models\Badge;
use App\Models\EvaluationQuestion;
use App\Models\ProgramEvaluation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;

test('teks dialek yang tersimpan diganti bahasa Indonesia baku', function () {
    $badge = Badge::factory()->create(['slug' => 'nyanda-absen-7-hari', 'name' => 'Nyanda Absen 7 Hari']);
    $renamed = Badge::factory()->create(['slug' => 'pande-speaking', 'name' => 'Nama dari admin']);
    $evaluation = ProgramEvaluation::factory()->create(['description' => 'Pendapat ngana penting.']);
    $question = EvaluationQuestion::factory()->for($evaluation, 'evaluation')->create(['body' => 'Apakah ngana puas?']);
    $untouched = EvaluationQuestion::factory()->for($evaluation, 'evaluation')->create(['body' => 'Saran untuk mangana dan program?']);

    DB::table('notifications')->insert([
        'id' => $id = (string) Str::uuid(),
        'type' => 'uji',
        'notifiable_type' => 'user',
        'notifiable_id' => User::factory()->create()->id,
        'data' => json_encode(['title' => 'Lencana baru: Nyanda Absen 7 Hari', 'body' => 'Ngana so mencapai level Jahe (800 poin). Torang Go Global!', 'url' => null]),
    ]);

    $result = app(ReplaceDialectText::class)->handle();

    expect($result)->toBe(['badges' => 1, 'notifications' => 1, 'evaluations' => 1, 'questions' => 1])
        ->and($badge->fresh()->name)->toBe('Hadir 7 Hari Beruntun')
        ->and($renamed->fresh()->name)->toBe('Nama dari admin')
        ->and($evaluation->fresh()->description)->toBe('Pendapat kamu penting.')
        ->and($question->fresh()->body)->toBe('Apakah kamu puas?')
        ->and($untouched->fresh()->body)->toBe('Saran untuk mangana dan program?')
        ->and(json_decode(DB::table('notifications')->where('id', $id)->value('data'), true))->toBe([
            'title' => 'Lencana baru: Hadir 7 Hari Beruntun',
            'body' => 'Kamu sudah mencapai level Jahe (800 poin). Torang Go Global!',
            'url' => null,
        ]);

    // Dijalankan ulang tidak mengubah apa pun.
    expect(array_sum(app(ReplaceDialectText::class)->handle()))->toBe(0);
});

test('teks aplikasi tidak memakai dialek selain tagline', function () {
    $files = Finder::create()->files()->name(['*.php', '*.js'])->notName('ReplaceDialectText.php')
        ->in([app_path(), resource_path('views'), resource_path('js'), database_path('seeders')]);
    $found = [];

    foreach ($files as $file) {
        $text = str_ireplace('Torang Go Global', '', $file->getContents());

        if (preg_match_all('/\b(ngana|ngoni|nyanda|torang|kitorang|blajar|neh|pande|pigi|bekeng)\b(?!-)/i', $text, $matches)) {
            $found[$file->getRelativePathname()] = array_unique($matches[0]);
        }
    }

    // Slug lencana (nyanda-absen-7-hari, pande-speaking) adalah kunci data, bukan teks tampilan.
    expect($found)->toBe([]);
});
