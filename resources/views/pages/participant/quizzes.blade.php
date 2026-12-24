<?php

use App\Enums\AttemptStatus;
use App\Models\Quiz;
use App\Support\Week;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Quiz & ujian')] class extends Component {
    /** current = bisa dikerjakan & akan datang, done = selesai */
    #[Url]
    public string $tab = 'current';

    public function mount(): void
    {
        if (! in_array($this->tab, ['current', 'done'], true)) {
            $this->tab = 'current';
        }
    }

    public function with(): array
    {
        $user = auth()->user();

        $quizzes = Quiz::query()->visibleTo($user)
            ->withCount('questions')
            ->with(['classroom.batch', 'attempts' => fn ($q) => $q->where('user_id', $user->id)->latest('id')])
            ->orderBy('opens_at')
            ->get();

        $groups = ['active' => collect(), 'upcoming' => collect(), 'done' => collect()];

        foreach ($quizzes as $quiz) {
            $inProgress = $quiz->attempts->firstWhere('status', AttemptStatus::InProgress);
            $left = $quiz->max_attempts - $quiz->attempts->count();

            if ($inProgress || ($quiz->isOpen() && $left > 0)) {
                $groups['active']->push($quiz);
            } elseif ($quiz->opens_at?->isFuture() && ! $quiz->isClosed()) {
                $groups['upcoming']->push($quiz);
            } else {
                $groups['done']->push($quiz);
            }
        }

        if ($this->tab === 'done') {
            // Selesai: dikelompokkan per minggu, yang terbaru di atas.
            $sections = $groups['done']
                ->sort(fn (Quiz $a, Quiz $b) => [$b->weekDate()->getTimestamp(), $b->id] <=> [$a->weekDate()->getTimestamp(), $a->id])
                ->groupBy(fn (Quiz $quiz) => Week::label($quiz->weekDate()))
                ->map(fn ($items, $label) => ['key' => 'done', 'label' => $label, 'items' => $items])
                ->values();
        } else {
            $sections = collect([
                ['key' => 'active', 'label' => __('Bisa dikerjakan'), 'items' => $groups['active']],
                ['key' => 'upcoming', 'label' => __('Akan datang'), 'items' => $groups['upcoming']],
            ])->filter(fn (array $section) => $section['items']->isNotEmpty())->values();
        }

        return [
            'sections' => $sections,
            'counts' => ['current' => $groups['active']->count() + $groups['upcoming']->count(), 'done' => $groups['done']->count()],
        ];
    }
}; ?>

<div class="mx-auto max-w-2xl">
    <x-page-header :title="__('Quiz & ujian')" :subtitle="__('Quiz, pretest, posttest, dan tryout kelasmu.')" />

    <flux:radio.group wire:model.live="tab" variant="segmented" class="mb-4" :aria-label="__('Tampilkan quiz')" data-test="quiz-tabs">
        <flux:radio value="current" :label="__('Berjalan (:current)', ['current' => $counts['current']])" />
        <flux:radio value="done" :label="__('Selesai (:done)', ['done' => $counts['done']])" />
    </flux:radio.group>

    @foreach ($sections as $section)
        @php($key = $section['key'])
        <h2 @class(['mb-2 text-sm font-bold uppercase tracking-wide text-hutan/60 dark:text-santan/60', 'mt-5' => ! $loop->first]) data-test="quiz-section">{{ $section['label'] }}</h2>
        <div class="space-y-2">
            @foreach ($section['items'] as $quiz)
                @php($last = $quiz->attempts->first())
                <x-card wire:key="pq-{{ $quiz->id }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap gap-1"><x-status-badge :status="$quiz->type" /></div>
                            <p class="mt-1 font-semibold">{{ $quiz->title }}</p>
                            <p class="text-xs text-hutan/60 dark:text-santan/60">
                                {{ __(':questions_count soal · :duration_minutes menit', ['questions_count' => $quiz->questions_count, 'duration_minutes' => $quiz->duration_minutes]) }}
                                @if ($quiz->closes_at) {{ __('· tutup :date', ['date' => tanggal_jam($quiz->closes_at)]) }} @endif
                                @if ($key === 'upcoming') {{ __('· dibuka :date', ['date' => tanggal_jam($quiz->opens_at)]) }} @endif
                            </p>
                        </div>
                        <div class="shrink-0 text-end">
                            @if ($key === 'active')
                                <flux:button size="sm" variant="primary" icon="play" :href="route('quizzes.take', $quiz)" wire:navigate>
                                    {{ $last?->status === AttemptStatus::InProgress ? __('Lanjutkan') : __('Mulai') }}
                                </flux:button>
                            @elseif ($key === 'upcoming')
                                <flux:badge size="sm" color="sky" icon="clock">{{ __('Segera') }}</flux:badge>
                            @elseif ($last)
                                @if ($quiz->resultsVisible() && $last->percentage !== null)
                                    <a href="{{ route('quizzes.result', $last) }}" wire:navigate class="font-display text-2xl font-bold text-woka">{{ angka($last->percentage, 0) }}</a>
                                @else
                                    <a href="{{ route('quizzes.result', $last) }}" wire:navigate><x-status-badge :status="$last->status" /></a>
                                @endif
                            @else
                                <flux:badge size="sm" color="zinc">{{ __('Tidak dikerjakan') }}</flux:badge>
                            @endif
                        </div>
                    </div>
                </x-card>
            @endforeach
        </div>
    @endforeach

    @if ($sections->isEmpty())
        @if ($tab === 'done')
            <x-empty-state icon="pencil-square" :title="__('Belum ada quiz yang selesai')" :description="__('Quiz yang sudah kamu kerjakan atau sudah ditutup akan pindah ke sini.')" />
        @elseif ($counts['done'] > 0)
            <x-empty-state icon="pencil-square" :title="__('Tidak ada quiz yang bisa dikerjakan')" :description="__('Nilai quiz sebelumnya ada di tombol Selesai.')" />
        @else
            <x-empty-state icon="pencil-square" :title="__('Belum ada quiz')" />
        @endif
    @endif
</div>
