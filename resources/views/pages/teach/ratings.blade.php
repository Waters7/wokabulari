<?php

use App\Models\TeacherRating;
use App\Services\RatingSummary;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Rating saya')] class extends Component {
    #[Url]
    public int $weeks = 4;

    public function with(RatingSummary $summary): array
    {
        $to = now()->startOfWeek();
        $teacher = auth()->user();

        return [
            'row' => $summary->teachers($to->subWeeks(max($this->weeks - 1, 0)), $to, $teacher->id)->first(),
            'aspects' => array_map('__', TeacherRating::ASPECTS),
            'trend' => $summary->weeklyTrend(TeacherRating::query()->where('teacher_id', $teacher->id)),
        ];
    }
}; ?>

<div class="mx-auto max-w-2xl">
    <x-page-header :title="__('Rating saya')" :subtitle="__('Masukan mingguan dari peserta kelas. Penilai anonim tidak ditampilkan namanya.')">
        <x-slot:actions>
            <flux:select wire:model.live="weeks" size="sm" class="max-w-48" :aria-label="__('Rentang')">
                <flux:select.option value="1">{{ __('Minggu ini') }}</flux:select.option>
                <flux:select.option value="4">{{ __('4 minggu terakhir') }}</flux:select.option>
                <flux:select.option value="12">{{ __('12 minggu terakhir') }}</flux:select.option>
                <flux:select.option value="52">{{ __('1 tahun terakhir') }}</flux:select.option>
            </flux:select>
        </x-slot:actions>
    </x-page-header>

    @if ($row)
        <x-rating-summary :summary="$row" :aspects="$aspects" :title="__('Rata-rata Anda')" :anonymous-aware="true" class="mb-4" />
    @else
        <x-empty-state icon="star" :title="__('Belum ada rating')" :description="__('Peserta mengisi rating pengajar setiap minggu; pengingat dikirim tiap Jumat.')" class="mb-4" />
    @endif

    <x-card :title="__('Tren rata-rata mingguan')">
        <div class="h-48" wire:ignore x-data="chart({ type: 'line', data: { labels: @js($trend['labels']), datasets: [{ label: @js(__('Rata-rata')), data: @js($trend['values']), spanGaps: true }] }, max: 5 })">
            <canvas x-ref="canvas"></canvas>
        </div>
    </x-card>
</div>
