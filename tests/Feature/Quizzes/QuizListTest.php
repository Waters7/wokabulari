<?php

use App\Enums\QuizStatus;
use App\Models\Classroom;
use App\Models\Quiz;
use App\Support\Week;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    // Kamis, 17 Desember 2026 (WITA)
    $this->travelTo(Carbon::parse('2026-12-17 10:00'));
});

test('label minggu Senin–Minggu: relatif untuk minggu dekat, rentang tanggal untuk yang lain', function () {
    expect(Week::label(Carbon::parse('2026-12-14')))->toBe('Minggu ini · 14–20 Des')
        ->and(Week::label(Carbon::parse('2026-12-20 23:00')))->toBe('Minggu ini · 14–20 Des')
        ->and(Week::label(Carbon::parse('2026-12-21')))->toBe('Minggu depan · 21–27 Des')
        ->and(Week::label(Carbon::parse('2026-12-09')))->toBe('Minggu lalu · 7–13 Des')
        ->and(Week::label(Carbon::parse('2026-12-02')))->toBe('30 Nov – 6 Des')
        ->and(Week::label(Carbon::parse('2027-01-01')))->toBe('28 Des – 3 Jan 2027')
        ->and(Week::label(Carbon::parse('2025-12-03')))->toBe('1–7 Des 2025');
});

/**
 * Empat quiz di satu kelas: berjalan minggu ini, draf minggu depan, tutup minggu lalu, dan ditutup manual.
 *
 * @return array{0: Classroom, 1: array<string, Quiz>}
 */
function weeklyQuizzes(): array
{
    $classroom = Classroom::factory()->withParticipants(1)->create();
    $make = fn (string $title, array $state) => Quiz::factory()->for($classroom)->create(['title' => $title] + $state);

    return [$classroom, [
        'this' => $make('Quiz Minggu Ini', ['opens_at' => '2026-12-16 08:00', 'closes_at' => '2026-12-19 17:00']),
        'next' => $make('Pretest Minggu Depan', ['status' => QuizStatus::Draft, 'opens_at' => '2026-12-22 08:00', 'closes_at' => '2026-12-22 17:00']),
        'past' => $make('Posttest Minggu Lalu', ['opens_at' => '2026-12-08 08:00', 'closes_at' => '2026-12-08 17:00']),
        'closed' => $make('Quiz Ditutup Manual', ['status' => QuizStatus::Closed, 'opens_at' => '2026-12-02 08:00', 'closes_at' => '2026-12-30 17:00']),
    ]];
}

test('scope ended dan notEnded saling melengkapi; draf tidak pernah dianggap lewat', function () {
    [, $q] = weeklyQuizzes();
    $q['next']->update(['opens_at' => '2026-12-01 08:00', 'closes_at' => '2026-12-01 17:00']);

    expect(Quiz::ended()->pluck('id')->sort()->values()->all())->toBe(collect([$q['past']->id, $q['closed']->id])->sort()->values()->all())
        ->and(Quiz::notEnded()->pluck('id')->sort()->values()->all())->toBe(collect([$q['this']->id, $q['next']->id])->sort()->values()->all());
});

test('pengajar: daftar berjalan per minggu, minggu berjalan di atas; draf dan yang lewat di tombol sendiri', function () {
    [$classroom, $q] = weeklyQuizzes();
    Quiz::factory()->for($classroom)->create(['title' => 'Draf Tanpa Jadwal', 'status' => QuizStatus::Draft, 'opens_at' => null, 'closes_at' => null]);
    Quiz::factory()->for($classroom)->create(['title' => 'Quiz Minggu Depan', 'opens_at' => '2026-12-22 08:00', 'closes_at' => '2026-12-23 17:00']);

    Livewire::actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->assertSet('tab', 'current')
        ->assertSee(['Berjalan (2)', 'Draf (2)', 'Sudah lewat (2)'])
        ->assertSeeInOrder(['Minggu ini · 14–20 Des', 'Quiz Minggu Ini', 'Minggu depan · 21–27 Des', 'Quiz Minggu Depan'])
        ->assertDontSee(['Pretest Minggu Depan', 'Draf Tanpa Jadwal', 'Posttest Minggu Lalu', 'Quiz Ditutup Manual']);

    // Draf: tanpa label minggu, yang terakhir diubah di atas.
    $this->travel(1)->minutes();
    $q['next']->touch();
    Livewire::withQueryParams(['tab' => 'draft'])->actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->assertSeeInOrder(['Draf belum terlihat peserta', 'Pretest Minggu Depan', 'Draf Tanpa Jadwal'])
        ->assertDontSeeHtml('data-test="quiz-week"')
        ->assertDontSee(['Quiz Minggu Ini', 'Posttest Minggu Lalu']);

    Livewire::withQueryParams(['tab' => 'past'])->actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->assertSeeInOrder(['Minggu lalu · 7–13 Des', 'Posttest Minggu Lalu', '30 Nov – 6 Des', 'Quiz Ditutup Manual'])
        ->assertDontSee(['Quiz Minggu Ini', 'Pretest Minggu Depan']);
});

test('pengajar: tombol tersimpan di alamat, filter jenis ikut menghitung, dan isian alamat yang salah kembali ke Berjalan', function () {
    [$classroom] = weeklyQuizzes();

    Livewire::withQueryParams(['tab' => 'past'])->actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->assertSee('Posttest Minggu Lalu')
        ->assertDontSee('Quiz Minggu Ini');

    Livewire::withQueryParams(['tab' => 'apa-saja'])->actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->assertSet('tab', 'current')
        ->assertSee('Quiz Minggu Ini');

    Quiz::factory()->for($classroom)->create(['title' => 'Tryout Lama', 'type' => 'tryout', 'opens_at' => '2026-11-02 08:00', 'closes_at' => '2026-11-02 10:00']);
    Livewire::actingAs($classroom->teacher)->test('pages::teach.quizzes')
        ->set('type', 'tryout')
        ->assertSee(['Berjalan (0)', 'Draf (0)', 'Sudah lewat (1)', 'Tidak ada quiz berjalan', 'tombol Sudah lewat']);
});

test('peserta: tombol Selesai berisi quiz yang lewat, dikelompokkan per minggu dengan yang terbaru di atas', function () {
    [$classroom] = weeklyQuizzes();
    Quiz::factory()->for($classroom)->create(['title' => 'Quiz Besok', 'opens_at' => '2026-12-18 08:00', 'closes_at' => '2026-12-18 17:00']);
    $participant = $classroom->participants->first();

    Livewire::actingAs($participant)->test('pages::participant.quizzes')
        ->assertSee(['Berjalan (2)', 'Selesai (2)'])
        ->assertSeeInOrder(['Bisa dikerjakan', 'Quiz Minggu Ini', 'Akan datang', 'Quiz Besok'])
        ->assertDontSee(['Posttest Minggu Lalu', 'Pretest Minggu Depan'])
        ->set('tab', 'done')
        ->assertSee('Posttest Minggu Lalu');

    Livewire::withQueryParams(['tab' => 'done'])->actingAs($participant)->test('pages::participant.quizzes')
        ->assertSeeInOrder(['Minggu lalu · 7–13 Des', 'Posttest Minggu Lalu', '30 Nov – 6 Des', 'Quiz Ditutup Manual'])
        ->assertDontSee('Quiz Besok');

    $this->actingAs($participant)->get(route('quizzes.index', ['tab' => 'done']))->assertOk()->assertSee('Posttest Minggu Lalu')->assertDontSee('Quiz Besok');
});
