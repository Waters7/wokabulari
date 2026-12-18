<?php

use App\Enums\QuestionType;
use App\Models\Quiz;
use App\Services\GradeService;
use App\Services\Reports\QuizPaper;
use App\Support\Letterhead;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Cetak quiz')] class extends Component {
    public Quiz $quiz;

    /** soal | hasil | semua */
    #[Url(as: 'bagian')]
    public string $part = 'soal';

    /** Tampilkan kunci jawaban (lembar pengajar) atau tidak (lembar peserta). */
    #[Url(as: 'kunci')]
    public bool $withKey = false;

    public function mount(Quiz $quiz): void
    {
        $this->authorize('manage', $quiz);
        $this->quiz = $quiz->load(['classroom.language', 'classroom.batch', 'teacher']);
        $this->part = in_array($this->part, ['soal', 'hasil', 'semua'], true) ? $this->part : 'soal';
    }

    public function with(QuizPaper $paper, GradeService $grades): array
    {
        \App\Support\Locale::apply('id'); // dokumen resmi selalu berbahasa Indonesia
        $questions = $paper->questions($this->quiz);

        return [
            'paper' => $paper,
            'grades' => $grades,
            'questions' => $questions,
            'totalPoints' => $questions->sum('points'),
            'results' => $this->part === 'soal' ? null : $paper->results($this->quiz),
            'isCjk' => $this->quiz->classroom->language->isCjk(),
            'kop' => Letterhead::urls(),
        ];
    }
}; ?>

<div class="mx-auto max-w-3xl print:max-w-none">
    @if ($isCjk)<x-cjk-fonts />@endif

    <div class="mb-4 space-y-3 print:hidden">
        <a href="{{ route('teach.quizzes.show', $quiz) }}" wire:navigate class="inline-flex items-center gap-1 text-sm font-semibold text-woka hover:underline dark:text-woka-light">
            <flux:icon.arrow-left class="size-4" /> {{ __('Kembali ke quiz') }}
        </a>
        <div class="flex flex-wrap items-end gap-3">
            <flux:radio.group wire:model.live="part" variant="segmented" :label="__('Yang dicetak')">
                <flux:radio value="soal">{{ __('Soal') }}</flux:radio>
                <flux:radio value="hasil">{{ __('Hasil') }}</flux:radio>
                <flux:radio value="semua">{{ __('Soal + hasil') }}</flux:radio>
            </flux:radio.group>
            @if ($part !== 'hasil')
                <flux:switch wire:model.live="withKey" :label="__('Tampilkan kunci jawaban')" />
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button variant="primary" icon="printer" x-on:click="window.print()">{{ __('Cetak') }}</flux:button>
            <flux:button icon="arrow-down-tray" :href="route('teach.quizzes.excel', $quiz)">{{ __('Unduh Excel (soal + hasil)') }}</flux:button>
        </div>
        @if ($part !== 'hasil')
            <p class="text-xs text-hutan/60 dark:text-santan/60">{{ $withKey ? __('Lembar pengajar: kunci jawaban ikut tercetak. Jangan dibagikan ke peserta.') : __('Lembar peserta: tanpa kunci jawaban, dengan tempat menulis nama dan jawaban.') }}</p>
        @endif
    </div>

    <article class="rounded-2xl bg-white p-5 text-hutan ring-1 ring-woka-100 sm:p-8 dark:bg-hutan-900 dark:text-santan dark:ring-hutan-800 print:rounded-none print:p-0 print:ring-0" data-test="quiz-paper">
        {{-- Kop surat Kemenkes Poltekkes Manado (latar putih agar tetap terbaca di mode gelap) --}}
        <div class="-mx-2 mb-3 flex items-center justify-between gap-3 rounded-lg bg-white px-2 py-1 print:mx-0 print:px-0" data-test="letterhead">
            <img src="{{ $kop['logo'] }}" alt="{{ __('Kemenkes Poltekkes Manado') }}" class="h-9 w-auto sm:h-12 print:h-12">
            <img src="{{ $kop['institution'] }}" alt="{{ __('Politeknik Kesehatan Manado') }}" class="h-14 w-auto sm:h-20 print:h-20">
        </div>
        <header class="border-b-2 border-woka pb-3">
            <p class="text-xs font-semibold uppercase tracking-wide text-hutan/60 dark:text-santan/60">{{ setting('program.name') }}</p>
            <h1 class="mt-1 font-display text-2xl font-extrabold">{{ $quiz->title }}</h1>
            <p class="mt-1 text-sm">{{ __(':label · :label_b · :duration_minutes menit · :count soal · :count_b poin', ['label' => $quiz->classroom->label(), 'label_b' => $quiz->type->label(), 'duration_minutes' => $quiz->duration_minutes, 'count' => $questions->count(), 'count_b' => poin($totalPoints)]) }}
                @if ($quiz->opens_at) · {{ tanggal($quiz->opens_at, 'j F Y') }}@endif</p>
        </header>

        @if ($part !== 'hasil')
            @unless ($withKey)
                <div class="mt-4 grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2 print:grid-cols-2">
                    @foreach (['Nama', 'NIS', 'Kelas', 'Tanggal'] as $field)
                        <p class="flex items-end gap-2">{{ $field }}<span class="mb-1 flex-1 border-b border-dotted border-hutan/50"></span></p>
                    @endforeach
                </div>
            @endunless

            <ol class="mt-5 space-y-5" data-test="paper-questions">
                @foreach ($questions as $item)
                    @php
                        $question = $item['question'];
                    @endphp
                    <li class="break-inside-avoid" wire:key="pq-{{ $question->id }}">
                        <div class="flex gap-3">
                            <span class="w-6 shrink-0 text-right font-bold">{{ $item['no'] }}.</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-3">
                                    <x-reading-text :text="$question->body" :reading="$question->reading" :display="$quiz->reading_display" as="p" class="whitespace-pre-line font-semibold" />
                                    <span class="shrink-0 text-xs text-hutan/60 dark:text-santan/60">{{ jumlah(':count poin', (float) $item['points'], ['count' => poin($item['points'])]) }}</span>
                                </div>
                                @if ($question->pivot->section)<p class="text-xs text-hutan/60 dark:text-santan/60">{{ $question->pivot->section }}</p>@endif

                                @if ($question->hasImage())
                                    <img src="{{ $question->mediaUrl() }}" alt="{{ __('Gambar soal :value', ['value' => $item['no']]) }}" class="mt-2 max-h-56 rounded-lg object-contain">
                                @elseif ($question->media_path)
                                    <p class="mt-1 text-xs italic text-hutan/60 dark:text-santan/60">{{ __('(Soal dengan audio — diputar dari aplikasi)') }}</p>
                                @endif

                                @if ($item['options'])
                                    <ul @class(['mt-2 gap-x-6 gap-y-1 text-sm', 'grid grid-cols-2' => $question->type !== QuestionType::MultipleChoice && $question->type !== QuestionType::Listening, 'space-y-1' => in_array($question->type, [QuestionType::MultipleChoice, QuestionType::Listening], true)])>
                                        @foreach ($item['options'] as $choice)
                                            @php
                                                $right = $withKey && $choice['option']->is_correct;
                                                $lettered = in_array($question->type, [QuestionType::MultipleChoice, QuestionType::Listening], true);
                                            @endphp
                                            <li @class(['flex items-start gap-2', 'font-bold text-woka dark:text-woka-light' => $right])>
                                                <span class="inline-flex size-5 shrink-0 items-center justify-center rounded-full border border-hutan/40 text-xs {{ $right ? 'border-woka bg-woka text-white' : '' }}">{{ $lettered ? $choice['label'] : '' }}</span>
                                                <span>@if ($lettered)<x-reading-text :text="$choice['option']->body" :reading="$choice['option']->reading" :display="$quiz->reading_display" />@else{{ $choice['label'] }}@endif @if ($right)✓@endif</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @elseif ($question->type === QuestionType::Matching)
                                    <div class="mt-2 grid grid-cols-2 gap-x-6 text-sm">
                                        <ul class="space-y-1">
                                            @foreach ($question->options as $option)
                                                <li class="flex items-end gap-2"><x-reading-text :text="$option->body" :reading="$option->reading" :display="$quiz->reading_display" />
                                                    @if ($withKey)<span class="font-bold text-woka dark:text-woka-light">→ {{ $option->match_key }}</span>@else<span class="mb-1 flex-1 border-b border-dotted border-hutan/50"></span>@endif
                                                </li>
                                            @endforeach
                                        </ul>
                                        @unless ($withKey)
                                            <ul class="space-y-1 text-hutan/80 dark:text-santan/80">
                                                @foreach ($question->options->pluck('match_key')->sort()->values() as $key)
                                                    <li>• {{ $key }}</li>
                                                @endforeach
                                            </ul>
                                        @endunless
                                    </div>
                                @elseif ($withKey)
                                    @if ($item['key'])
                                        <p class="mt-2 whitespace-pre-line rounded-lg bg-woka-50 px-3 py-2 text-sm dark:bg-hutan-800"><strong>{{ $question->type->isAutoGraded() ? __('Kunci') : __('Pembahasan') }}:</strong> {{ $item['key'] }}</p>
                                    @endif
                                @else
                                    @foreach (range(1, $question->type === QuestionType::ShortAnswer ? 1 : 4) as $line)
                                        <div class="mt-5 border-b border-dotted border-hutan/50"></div>
                                    @endforeach
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($results)
            <section @class(['mt-6', 'print:break-before-page' => $part === 'semua']) data-test="paper-results">
                <h2 class="font-display text-lg font-bold">{{ __('Hasil') }}</h2>
                <p class="mb-2 text-sm text-hutan/70 dark:text-santan/70">
                    {{ __(':value dinilai · rata-rata :value_b · tertinggi :value_c · terendah :value_d · lulus (≥ :count) :value_e peserta', ['value' => $results['graded'], 'value_b' => $results['average'] !== null ? angka($results['average'], 1) : '–', 'value_c' => $results['highest'] !== null ? angka($results['highest'], 1) : '–', 'value_d' => $results['lowest'] !== null ? angka($results['lowest'], 1) : '–', 'count' => angka($quiz->passing_score), 'value_e' => $results['passed']]) }}
                    @if ($results['missing']->isNotEmpty()) {{ __('· belum mengerjakan :count', ['count' => $results['missing']->count()]) }}@endif
                </p>
                <div class="overflow-x-auto print:overflow-visible">
                    {{-- Lebar kolom tetap agar tabel tidak melebihi kertas; nama panjang turun ke baris berikut --}}
                    <table class="w-full min-w-[36rem] table-fixed text-sm print:min-w-0" data-test="results-table">
                        <colgroup>
                            <col class="w-10"><col><col class="w-28"><col class="w-20"><col class="w-16"><col class="w-20"><col class="w-24">
                        </colgroup>
                        <thead>
                            <tr class="border-b-2 border-woka text-left text-xs uppercase">
                                <th class="py-1.5 pe-2">{{ __('No') }}</th><th class="py-1.5 pe-2">{{ __('Nama') }}</th><th class="py-1.5 pe-2">{{ __('NIS') }}</th><th class="py-1.5 pe-2 text-right">{{ __('Skor') }}</th>
                                <th class="py-1.5 pe-2 text-right">{{ __('Nilai') }}</th><th class="py-1.5 pe-2 text-center">{{ __('Predikat') }}</th><th class="py-1.5">{{ __('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-woka-100 dark:divide-hutan-800">
                            @foreach ($results['rows'] as $row)
                                @php
                                    $attempt = $row['attempt'];
                                @endphp
                                <tr wire:key="pr-{{ $attempt->id }}" class="break-inside-avoid">
                                    <td class="py-1.5 pe-2 align-top font-bold tabular-nums">{{ $row['rank'] ?? '–' }}</td>
                                    <td class="break-words py-1.5 pe-2 align-top font-semibold">{{ $attempt->user->name }}</td>
                                    <td class="break-words py-1.5 pe-2 align-top">{{ $attempt->user->username ?: '–' }}</td>
                                    <td class="whitespace-nowrap py-1.5 pe-2 text-right align-top tabular-nums">{{ $attempt->score !== null ? poin($attempt->score).'/'.poin($attempt->max_score) : '–' }}</td>
                                    <td class="py-1.5 pe-2 text-right align-top font-bold tabular-nums">{{ $attempt->percentage !== null ? angka($attempt->percentage, 1) : '–' }}</td>
                                    <td class="py-1.5 pe-2 text-center align-top">{{ $grades->grade($attempt->percentage) ?? '–' }}</td>
                                    <td class="py-1.5 align-top">{{ $attempt->status->label() }}</td>
                                </tr>
                            @endforeach
                            @foreach ($results['missing'] as $user)
                                <tr wire:key="pm-{{ $user->id }}" class="text-hutan/60 dark:text-santan/60">
                                    <td class="py-1.5 pe-2 align-top">–</td><td class="break-words py-1.5 pe-2 align-top">{{ $user->name }}</td><td class="break-words py-1.5 pe-2 align-top">{{ $user->username ?: '–' }}</td>
                                    <td colspan="4" class="py-1.5 align-top">{{ __('Belum mengerjakan') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <footer class="mt-8 flex flex-wrap items-end justify-between gap-4 text-sm">
            <p class="text-xs text-hutan/60 dark:text-santan/60" data-test="printed-at">{{ __('Dicetak: :date pukul :time WITA oleh :name', ['date' => tanggal(now(), 'l, j F Y'), 'time' => jam(now()), 'name' => auth()->user()->name]) }}</p>
            <div class="w-56 text-center">
                <p>{{ __('Manado, :date', ['date' => tanggal(now())]) }}</p>
                <p>{{ __('Pengajar') }}</p>
                <p class="mt-14 border-t border-hutan pt-1">{{ $quiz->teacher?->name ?? $quiz->classroom->teacher?->name }}</p>
            </div>
        </footer>
    </article>
</div>
