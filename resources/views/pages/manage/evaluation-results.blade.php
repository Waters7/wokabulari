<?php

use App\Enums\EvaluationQuestionType;
use App\Models\ProgramEvaluation;
use App\Services\Evaluations\EvaluationResults;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Hasil survei')] class extends Component {
    public ProgramEvaluation $evaluation;

    public function mount(ProgramEvaluation $evaluation): void
    {
        $this->authorize('view', $evaluation);
        $this->evaluation = $evaluation->load(['batches', 'questions']);
    }

    /** Kategori indeks kepuasan. @return array{0: string, 1: string} */
    public function indexLabel(?float $index): array
    {
        return EvaluationResults::indexCategory($index);
    }

    public function with(EvaluationResults $results): array
    {
        return [
            'summary' => $results->summary($this->evaluation),
            'likertLabels' => EvaluationQuestionType::likertLabels(),
            'canManage' => auth()->user()->can('evaluation.manage'),
        ];
    }
}; ?>

<div>
    @php([$stateLabel, $stateColor] = $evaluation->state())
    <x-page-header :title="$evaluation->title" :back="route('manage.evaluations.index')"
                   :subtitle="__(':evaluation · :evaluation_2 · tenggat :closes_at', ['evaluation' => $evaluation->category->label(), 'evaluation_2' => $evaluation->batches->pluck('name')->join(', '), 'closes_at' => tanggal_jam($evaluation->closes_at)])">
        <x-slot:actions>
            <flux:dropdown align="end">
                <flux:button icon="arrow-down-tray" icon:trailing="chevron-down">{{ __('Unduh') }}</flux:button>
                <flux:menu>
                    <flux:menu.item icon="table-cells" :href="route('manage.evaluations.excel', $evaluation)">{{ __('Unduh Excel') }}</flux:menu.item>
                    <flux:menu.item icon="document-text" :href="route('manage.evaluations.pdf', $evaluation)">{{ __('Unduh PDF') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
            @if ($canManage)
                <flux:button icon="pencil-square" :href="route('manage.evaluations.edit', $evaluation)" wire:navigate>{{ __('Ubah') }}</flux:button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex flex-wrap gap-1">
        <flux:badge size="sm" :color="$stateColor">{{ $stateLabel }}</flux:badge>
        @if ($evaluation->is_anonymous)
            <flux:badge size="sm" icon="eye-slash">{{ __('Anonim — nama responden tidak disimpan') }}</flux:badge>
        @endif
    </div>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <x-card class="min-w-0">
            <p class="text-sm text-hutan/60 dark:text-santan/60">{{ __('Partisipasi') }}</p>
            <p class="font-display text-3xl font-extrabold">{{ $summary['rate'] !== null ? $summary['rate'].'%' : '–' }}</p>
            <p class="text-sm">{{ __(':value dari :value_b responden', ['value' => $summary['responded'], 'value_b' => $summary['target']]) }}</p>
            <a href="{{ route('manage.evaluations.completion', $evaluation) }}" wire:navigate class="mt-1 inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-woka hover:underline">{{ __('Lihat siapa yang belum mengisi') }} <flux:icon.arrow-right variant="micro" /></a>
        </x-card>
        <x-card class="min-w-0">
            @php([$label, $color] = $this->indexLabel($summary['index']))
            <p class="text-sm text-hutan/60 dark:text-santan/60">{{ __('Indeks kepuasan (0–100)') }}</p>
            <p class="font-display text-3xl font-extrabold" data-test="satisfaction-index">{{ $summary['index'] ?? '–' }}</p>
            <flux:badge size="sm" :color="$color">{{ $label }}</flux:badge>
        </x-card>
        <x-card class="min-w-0">
            <p class="mb-1 text-sm text-hutan/60 dark:text-santan/60">{{ __('Per kelompok') }}</p>
            @foreach ($summary['roles'] as $role => $row)
                <div class="flex justify-between text-sm">
                    <span>{{ $role === 'participant' ? __('Peserta') : __('Pengajar') }}</span>
                    <span class="font-semibold">{{ $row['responded'] }}/{{ $row['target'] }}</span>
                </div>
            @endforeach
        </x-card>
    </div>

    @if ($summary['aspects'])
        <x-card :title="__('Per aspek')" :subtitle="__('Diurutkan dari skor terendah: prioritas perbaikan di atas.')" class="mb-4">
            <ul class="space-y-2">
                @foreach ($summary['aspects'] as $aspect)
                    <li class="text-sm">
                        <div class="mb-1 flex justify-between gap-2">
                            <span class="min-w-0 truncate font-semibold">{{ $aspect['aspect'] }}</span>
                            <span class="shrink-0">{{ number_format($aspect['average'], 2, ',', '.') }} / 5 · <strong>{{ $aspect['index'] }}</strong></span>
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-woka-50 dark:bg-hutan-800">
                            <div @class(['h-full rounded-full', 'bg-red-500' => $aspect['index'] < 40, 'bg-amber-500' => $aspect['index'] >= 40 && $aspect['index'] < 60, 'bg-woka' => $aspect['index'] >= 60]) style="width: {{ $aspect['index'] }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    <h2 class="mb-2 text-sm font-bold uppercase tracking-wide text-hutan/60 dark:text-santan/60">{{ __('Per pertanyaan') }}</h2>
    <div class="space-y-3">
        @foreach ($summary['questions'] as $i => $row)
            @php($question = $row['question'])
            <x-card wire:key="qr-{{ $question->id }}" class="min-w-0">
                <div class="mb-2 flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-xs text-hutan/60 dark:text-santan/60">#{{ $i + 1 }} · {{ $question->aspect ?: __('Umum') }} · {{ $question->audience->label() }}</p>
                        <p class="font-semibold">{{ $question->body }}</p>
                    </div>
                    <span class="shrink-0 text-xs text-hutan/60 dark:text-santan/60">{{ __(':value jawaban', ['value' => $row['count']]) }}</span>
                </div>

                @if ($question->type === EvaluationQuestionType::Likert)
                    <p class="mb-2 text-sm">{{ __('Rata-rata') }} <strong>{{ $row['average'] !== null ? number_format($row['average'], 2, ',', '.') : '–' }}</strong> / 5</p>
                    @php($max = max(1, max($row['distribution'])))
                    <div class="space-y-1">
                        @foreach (array_reverse($row['distribution'], true) as $score => $count)
                            <div class="flex items-center gap-2 text-xs">
                                <span class="w-24 shrink-0">{{ $score }} · {{ $likertLabels[$score] }}</span>
                                <div class="h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-woka-50 dark:bg-hutan-800"><div class="h-full rounded-full bg-kunyit" style="width: {{ round($count / $max * 100) }}%"></div></div>
                                <span class="w-6 shrink-0 text-end">{{ $count }}</span>
                            </div>
                        @endforeach
                    </div>
                @elseif ($question->type === EvaluationQuestionType::Choice)
                    @php($max = max(1, max($row['choices'] ?: [0])))
                    <div class="space-y-1">
                        @foreach ($row['choices'] as $option => $count)
                            <div class="flex items-center gap-2 text-xs">
                                <span class="w-28 shrink-0 truncate">{{ $option }}</span>
                                <div class="h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-woka-50 dark:bg-hutan-800"><div class="h-full rounded-full bg-langit" style="width: {{ round($count / $max * 100) }}%"></div></div>
                                <span class="w-6 shrink-0 text-end">{{ $count }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    @forelse ($row['texts'] as $text)
                        <blockquote class="mb-2 border-s-4 border-woka-100 ps-3 text-sm dark:border-hutan-700">
                            {{ $text['text'] }}
                            @if ($text['author'])
                                <span class="block text-xs text-hutan/60 dark:text-santan/60">— {{ $text['author'] }}</span>
                            @endif
                        </blockquote>
                    @empty
                        <p class="text-sm text-hutan/60 dark:text-santan/60">{{ __('Belum ada isian.') }}</p>
                    @endforelse
                @endif
            </x-card>
        @endforeach
    </div>
</div>
