<?php

use App\Livewire\Concerns\ResolvesGuardianChild;
use App\Services\GradeReport;
use App\Services\GuardianOverview;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Nilai & catatan anak')] class extends Component {
    use ResolvesGuardianChild;

    public function with(GradeReport $grades, GuardianOverview $overview): array
    {
        $child = $this->child();
        // guardianView: hanya penilaian & catatan yang ditandai boleh dilihat wali.
        $report = $child ? $grades->for($child, guardianView: true) : null;

        return [
            'children' => $this->children(),
            'child' => $child,
            'report' => $report,
            'assignmentRate' => $child ? $overview->assignmentRate($child) : null,
        ];
    }
}; ?>

<div class="mx-auto max-w-2xl">
    <x-page-header :title="__('Nilai & catatan')" :subtitle="__('Penilaian periodik, pretest–posttest, tugas, dan catatan pengajar.')" />

    @if (! $child)
        <x-empty-state icon="link" :title="__('Belum ada anak terhubung')" :description="__('Tautkan anak terlebih dulu di menu Hubungkan Anak.')" />
    @else
        <x-guardian.child-switcher :children="$children" :child="$child" />

        @php($latest = $report['latest'])
        <div class="mb-4 grid grid-cols-2 gap-3">
            <x-stat :label="__('Nilai')" :value="$latest ? angka($latest->average).' · '.$latest->grade : '–'" :hint="$latest ? __('terakhir') : __('belum ada')" icon="chart-bar" />
            <x-stat :label="__('Tugas')" :hint="__('masuk')" :value="$assignmentRate !== null ? $assignmentRate.'%' : '–'" icon="clipboard-document-check" tone="kunyit" />
        </div>

        @if ($latest)
            <x-card :title="__('Perkembangan per aspek')" class="mb-4">
                <div class="h-56" wire:ignore x-data="chart(@js($report['lineChart']))"><canvas x-ref="canvas"></canvas></div>
            </x-card>
        @endif

        @if ($ngain = $report['sections']['quizzes']['ngain'] ?? null)
            <x-card :title="__('Pretest – posttest')" class="mb-4">
                <div class="grid grid-cols-3 gap-2 text-center">
                    <div><p class="text-xs text-hutan/60 dark:text-santan/60">{{ __('Pretest') }}</p><p class="font-display text-2xl font-bold">{{ $ngain['pre'] !== null ? angka($ngain['pre']) : '–' }}</p></div>
                    <div><p class="text-xs text-hutan/60 dark:text-santan/60">{{ __('Posttest') }}</p><p class="font-display text-2xl font-bold">{{ $ngain['post'] !== null ? angka($ngain['post']) : '–' }}</p></div>
                    <div><p class="text-xs text-hutan/60 dark:text-santan/60">{{ __('Peningkatan') }}</p><p class="font-display text-2xl font-bold text-woka">{{ $ngain['gain'] !== null ? angka($ngain['gain'] * 100).'%' : '–' }}</p></div>
                </div>
                @if ($ngain['category'] ?? null)
                    <p class="mt-2 text-center text-sm">{{ __('Kategori N-Gain:') }} <strong>{{ $ngain['category'] }}</strong></p>
                @endif
            </x-card>
        @endif

        <h2 class="mb-2 text-sm font-bold uppercase tracking-wide text-hutan/60 dark:text-santan/60">{{ __('Penilaian & catatan pengajar') }}</h2>
        <div class="space-y-3">
            @forelse ($report['timeline'] as $entry)
                @php($item = $entry['item'])
                <x-card wire:key="tl-{{ $entry['type'] }}-{{ $item->id }}">
                    @if ($entry['type'] === 'assessment')
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold">{{ __('Penilaian :period_label', ['period_label' => $item->periodLabel()]) }}</p>
                                <p class="text-sm text-hutan/60 dark:text-santan/60">{{ __('Rata-rata :count', ['count' => angka($item->average)]) }}</p>
                            </div>
                            <flux:badge :color="\App\Services\GradeService::color($item->grade)" size="lg">{{ $item->grade }}</flux:badge>
                        </div>
                        @if ($item->scores->isNotEmpty())
                            <div class="mt-2 flex flex-wrap gap-1 text-xs">
                                @foreach ($item->orderedScores() as $score)
                                    <span class="rounded-full bg-santan px-2 py-0.5 dark:bg-hutan-800">{{ $score->aspect->name }} {{ angka($score->score) }}</span>
                                @endforeach
                            </div>
                        @endif
                        @if ($item->feedback)
                            <p class="mt-2 text-sm">{{ $item->feedback }}</p>
                        @endif
                    @else
                        <p class="text-xs text-hutan/60 dark:text-santan/60">{{ tanggal($item->created_at) }} · {{ $item->teacher?->name }}@if ($item->aspect) · {{ $item->aspect->label() }}@endif</p>
                        <p class="mt-1 text-sm">{{ $item->note }}</p>
                    @endif
                </x-card>
            @empty
                <x-empty-state icon="chart-bar" :title="__('Belum ada penilaian')" :description="__('Penilaian dan catatan yang dibagikan pengajar akan tampil di sini.')" />
            @endforelse
        </div>
    @endif
</div>
