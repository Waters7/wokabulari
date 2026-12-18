<?php

use App\Enums\QuizType;
use App\Models\Classroom;
use App\Models\LearningSession;
use App\Models\Quiz;
use Livewire\Component;

new class extends Component {
    public LearningSession $session;

    public function with(): array
    {
        $user = auth()->user();
        // Urutan wajar dalam satu sesi: pretest di awal, posttest di akhir.
        $order = [QuizType::Pretest->value => 0, QuizType::Quiz->value => 1, QuizType::Posttest->value => 2, QuizType::Tryout->value => 3];

        $quizzes = Quiz::query()->where('learning_session_id', $this->session->id)
            ->withCount(['questions', 'attempts as finished_count' => fn ($q) => $q->where('status', '!=', 'in_progress')])
            ->get()
            ->sortBy(fn (Quiz $quiz) => [$order[$quiz->type->value] ?? 9, $quiz->id])
            ->values();

        // Sama dengan syarat menyimpan di halaman Quiz & ujian: kelas aktif yang ia ajar.
        $canCreate = $user->can('create', Quiz::class) && Classroom::query()->active()
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->taughtBy($user))
            ->whereKey($this->session->classroom_id)->exists();

        return [
            'quizzes' => $quizzes,
            'canCreate' => $canCreate,
            'missing' => collect([QuizType::Pretest, QuizType::Posttest])->reject(fn (QuizType $type) => $quizzes->contains('type', $type))->values(),
        ];
    }
}; ?>

<div class="space-y-3" data-test="session-quizzes">
    @if ($canCreate)
        <x-card>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="font-semibold">{{ __('Tambah ke sesi ini') }}</p>
                    <p class="text-sm text-hutan/60 dark:text-santan/60">{{ __('Kelas dan sesi sudah terisi. Jadwal bisa diubah sebelum diterbitkan.') }}</p>
                </div>
                <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                    @foreach ([QuizType::Pretest, QuizType::Posttest, QuizType::Quiz] as $type)
                        <flux:button size="sm" icon="plus" :href="route('teach.quizzes.index', ['buat' => $type->value, 'sesi' => $session->id])" wire:navigate
                                     :variant="$missing->contains($type) ? 'primary' : 'outline'" data-test="session-quiz-create-{{ $type->value }}">
                            {{ $type->label() }}
                        </flux:button>
                    @endforeach
                    <flux:button size="sm" icon="arrow-up-tray" :href="route('teach.quizzes.index', ['impor' => 1, 'sesi' => $session->id])" wire:navigate data-test="session-quiz-import">
                        {{ __('Import Excel') }}
                    </flux:button>
                </div>
            </div>
        </x-card>
    @endif

    @forelse ($quizzes as $quiz)
        @php($canOpen = auth()->user()->can('manage', $quiz))
        <x-card wire:key="session-quiz-{{ $quiz->id }}" @class(['transition hover:ring-woka-200 hover:shadow-sm' => $canOpen])>
            <{{ $canOpen ? 'a' : 'div' }} @if ($canOpen) href="{{ route('teach.quizzes.show', $quiz) }}" wire:navigate @endif class="block min-w-0">
                <p class="text-xs text-hutan/60 dark:text-santan/60">{{ $quiz->opens_at ? tanggal_jam($quiz->opens_at) : __('Tanpa jadwal') }}{{ $quiz->closes_at ? ' – '.tanggal_jam($quiz->closes_at) : '' }}</p>
                <p class="font-display text-lg font-bold">{{ $quiz->title }}</p>
                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                    <x-status-badge :status="$quiz->type" />
                    <x-status-badge :status="$quiz->status" />
                    <span>{{ __(':questions_count soal · :finished_count mengerjakan', ['questions_count' => $quiz->questions_count, 'finished_count' => $quiz->finished_count]) }}</span>
                </div>
            </{{ $canOpen ? 'a' : 'div' }}>
        </x-card>
    @empty
        <x-empty-state icon="pencil-square" :title="__('Belum ada quiz atau test di sesi ini')"
                       :description="$canCreate ? __('Buat pretest, posttest, atau quiz dengan tombol di atas, atau import dari templat Excel.') : __('Quiz yang ditautkan ke sesi ini akan tampil di sini.')" />
    @endforelse
</div>
