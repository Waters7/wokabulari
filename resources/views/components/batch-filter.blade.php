{{-- Pilih angkatan aktif atau arsip. Muncul hanya bila ada arsip yang boleh dibuka pengguna; $model = nama properti Livewire, $notice = tampilkan keterangan hanya baca. --}}
@props(['archive', 'model' => 'batch', 'notice' => true])

@if ($archive->finished->isNotEmpty())
    <div {{ $attributes->class('mb-4 space-y-2') }} data-test="batch-filter">
        <flux:select wire:model.live="{{ $model }}" :aria-label="__('Angkatan')" class="sm:max-w-xs">
            <flux:select.option value="">{{ __('Angkatan aktif') }}</flux:select.option>
            @foreach ($archive->finished as $finished)
                <flux:select.option :value="$finished->id">{{ __('Arsip: :name', ['name' => $finished->name]) }}</flux:select.option>
            @endforeach
        </flux:select>
        @if ($notice)
            <x-archive-notice :batch="$archive->selected" />
        @endif
    </div>
@endif
