<?php

use App\Http\Requests\LanguageRequest;
use App\Livewire\Concerns\WithCrudModal;
use App\Models\Language;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Bahasa')] class extends Component {
    use WithCrudModal;

    protected function modelClass(): string
    {
        return Language::class;
    }

    protected function defaults(): array
    {
        return ['code' => '', 'name' => '', 'exam_format' => '', 'reading_label' => ''];
    }

    protected function formRules(): array
    {
        return LanguageRequest::rulesFor($this->editingId ? Language::find($this->editingId) : null);
    }

    protected function labels(): array
    {
        return ['code' => __('kode'), 'name' => __('nama bahasa'), 'exam_format' => __('format ujian'), 'reading_label' => __('label bacaan')];
    }

    protected function deleteBlockedReason(Model $model): ?string
    {
        return $model->classrooms()->exists() ? __('Bahasa masih dipakai kelas.') : null;
    }

    public function with(): array
    {
        return ['languages' => Language::query()->withCount('classrooms')->orderBy('name')->paginate(20)];
    }
}; ?>

<div>
    <x-page-header :title="__('Bahasa')" :subtitle="__('Bahasa yang diajarkan beserta format ujian acuan.')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="create">{{ __('Bahasa baru') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @forelse ($languages as $language)
            <x-card wire:key="lang-{{ $language->id }}">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-3xl leading-none">{{ $language->flag() }}</p>
                        <p class="mt-2 font-display text-lg font-bold">{{ $language->name }}</p>
                        <p class="text-sm text-hutan/60 dark:text-santan/60">{{ __('Kode') }} <span class="font-mono">{{ $language->code }}</span> {{ __('· :classrooms_count kelas', ['classrooms_count' => $language->classrooms_count]) }}</p>
                    </div>
                    <div class="flex">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $language->id }})" :aria-label="__('Ubah')" />
                        <x-confirm-button action="delete({{ $language->id }})" :title="__('Hapus bahasa :name?', ['name' => $language->name])" />
                    </div>
                </div>
                <dl class="mt-3 space-y-1 text-sm">
                    <div class="flex justify-between gap-2"><dt class="text-hutan/60 dark:text-santan/60">{{ __('Ujian acuan') }}</dt><dd class="font-semibold">{{ $language->exam_format ?: '–' }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-hutan/60 dark:text-santan/60">{{ __('Bacaan') }}</dt><dd class="font-semibold">{{ $language->reading_label ?: '–' }}</dd></div>
                </dl>
            </x-card>
        @empty
            <x-empty-state class="sm:col-span-2 lg:col-span-4" :title="__('Belum ada bahasa')" />
        @endforelse
    </div>

    <flux:modal wire:model.self="showForm" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Ubah bahasa') : __('Bahasa baru') }}</flux:heading>
            <div class="grid grid-cols-3 gap-3">
                <flux:input wire:model="form.code" :label="__('Kode')" placeholder="en" required />
                <flux:input wire:model="form.name" :label="__('Nama')" :placeholder="__('Inggris')" class="col-span-2" required />
            </div>
            <flux:input wire:model="form.exam_format" :label="__('Format ujian acuan')" :placeholder="__('IELTS/TOEIC, HSK, JFT/JLPT, Goethe, TOPIK')" />
            <flux:input wire:model="form.reading_label" :label="__('Label bacaan')" :placeholder="__('Pinyin, Romaji, Romanisasi')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
