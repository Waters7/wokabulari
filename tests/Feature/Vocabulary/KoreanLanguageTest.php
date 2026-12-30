<?php

use App\Actions\Guardians\ManageGuardians;
use App\Models\Classroom;
use App\Models\Language;
use App\Models\VocabularyWord;
use App\Notifications\GuardianInvitationNotification;
use App\Services\DailyVocabulary;
use App\Services\EssayKeywordScorer;
use App\Services\QuizGrader;
use Database\Seeders\VocabularySeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Notification;

function runKoreanMigration(): void
{
    (require database_path('migrations/2026_12_30_000100_add_korean_language.php'))->up();
}

test('instalasi yang sudah berjalan mendapat bahasa Korea dan bank kosakatanya, sekali saja', function () {
    Language::factory()->create(['code' => 'zh', 'name' => 'Mandarin']);

    runKoreanMigration();
    $korean = Language::query()->where('code', 'ko')->sole();
    $total = VocabularyWord::query()->where('language_id', $korean->id)->count();

    expect($korean->only('name', 'exam_format', 'reading_label'))->toBe(['name' => 'Korea', 'exam_format' => 'TOPIK/EPS-TOPIK', 'reading_label' => 'Romanisasi'])
        ->and($korean->isCjk())->toBeTrue()
        ->and($korean->flag())->toBe('🇰🇷')
        ->and($korean->label())->toBe('Bahasa Korea')
        ->and($total)->toBeGreaterThanOrEqual(100)
        ->and(VocabularyWord::query()->where('word', '의사')->sole()->reading)->toBe('uisa');

    // Dijalankan ulang, juga lewat seeder: tidak ada yang digandakan.
    runKoreanMigration();
    $this->seed(VocabularySeeder::class);
    expect(Language::query()->where('code', 'ko')->count())->toBe(1)
        ->and(VocabularyWord::query()->where('language_id', $korean->id)->count())->toBe($total);
});

test('bahasa Korea yang sudah dibuat admin beserta kosakatanya tidak ditimpa', function () {
    $korean = Language::factory()->create(['code' => 'ko', 'name' => 'Korea Selatan', 'exam_format' => 'EPS-TOPIK']);
    $word = VocabularyWord::factory()->create(['language_id' => $korean->id, 'word' => '안녕']);

    runKoreanMigration();

    expect($korean->fresh()->only('name', 'exam_format'))->toBe(['name' => 'Korea Selatan', 'exam_format' => 'EPS-TOPIK'])
        ->and(VocabularyWord::query()->where('language_id', $korean->id)->pluck('id')->all())->toBe([$word->id]);
});

test('database baru tidak diisi migrasi karena bahasanya datang dari seeder', function () {
    runKoreanMigration();

    expect(Language::query()->count())->toBe(0);
});

test('peserta kelas Korea melihat kosakata Korea beserta bacaannya', function () {
    Language::factory()->create(['code' => 'zh', 'name' => 'Mandarin']);
    runKoreanMigration();
    $korean = Language::query()->where('code', 'ko')->sole();
    $classroom = Classroom::factory()->withParticipants(1)->create(['language_id' => $korean->id]);
    $participant = $classroom->participants->first();

    $first = app(DailyVocabulary::class)->for($participant)['words']->first();
    $this->actingAs($participant)->get(route('dashboard'))->assertOk()
        ->assertSee('Kosakata hari ini · Korea')->assertSee('ko-KR')->assertSee($first->word)->assertSee($first->reading);

    $participant->update(['locale' => 'ko']);
    $this->actingAs($participant->fresh())->get(route('dashboard'))->assertOk()->assertSee('오늘의 어휘 · 한국어');
});

test('teks hangeul ditandai sebagai bahasa Korea dengan romanisasi di atasnya', function () {
    expect(Blade::render('<x-reading-text text="안녕하세요" reading="annyeonghaseyo" />'))
        ->toContain('lang="ko"', '<rt>annyeonghaseyo</rt>');
});

test('kata kunci esai dan jawaban singkat mengenali hangeul dan kana', function () {
    $scorer = new EssayKeywordScorer;
    $korean = EssayKeywordScorer::parse('수영/suyeong, 축구/chukgu, 달리기');

    expect($scorer->matches('저는 수영하고 축구를 좋아합니다.', $korean))->toBe(2)
        ->and($scorer->matches('Suyeong, chukgu', $korean))->toBe(2)
        ->and($scorer->matches('저는 책을 읽습니다.', $korean))->toBe(0)
        // Sebagian perangkat mengirim hangeul terurai per huruf.
        ->and($scorer->matches(Normalizer::normalize('수영', Normalizer::FORM_D), $korean))->toBe(1)
        ->and($scorer->matches('すいえいが すきです', EssayKeywordScorer::parse('すいえい, サッカー')))->toBe(1)
        ->and(QuizGrader::normalize(' 안녕하세요. '))->toBe(QuizGrader::normalize('안녕하세요'));
});

test('undangan wali selalu berbahasa Indonesia walau pengirimnya memakai tampilan Korea', function () {
    Notification::fake();
    App::setLocale('ko');

    app(ManageGuardians::class)->invite(participant(), programAdmin(), '081234567890');

    Notification::assertSentTo(new AnonymousNotifiable, GuardianInvitationNotification::class, fn ($notification) => $notification->locale === 'id');
});
