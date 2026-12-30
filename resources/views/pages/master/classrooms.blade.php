<?php

use App\Enums\LocationType;
use App\Enums\Role;
use App\Http\Requests\ClassroomRequest;
use App\Livewire\Concerns\WithCrudModal;
use App\Models\Batch;
use App\Models\Classroom;
use App\Models\Language;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Kelas')] class extends Component {
    use WithCrudModal;

    #[Url]
    public ?int $batch = null;

    public function mount(): void
    {
        $this->batch ??= Batch::current()?->id;
    }

    protected function modelClass(): string
    {
        return Classroom::class;
    }

    protected function defaults(): array
    {
        return [
            'batch_id' => $this->batch ?? Batch::current()?->id,
            'language_id' => Language::query()->value('id'),
            'name' => '',
            'level' => '',
            'teacher_id' => null,
            'co_teacher_ids' => [],
            'location_id' => Location::query()->where('type', LocationType::Classroom)->value('id'),
        ];
    }

    protected function fillFrom(Model $model): array
    {
        return [
            ...$model->only(['batch_id', 'language_id', 'name', 'level', 'teacher_id', 'location_id']),
            'co_teacher_ids' => $model->teachers()->whereKeyNot($model->teacher_id ?? 0)->pluck('users.id')->map(fn ($id) => (string) $id)->all(),
        ];
    }

    protected function persist(array $data, ?Model $model): void
    {
        $model ??= new Classroom;
        $model->fill(collect($data)->except('co_teacher_ids')->all())->save();
        // Tim pengajar: pengajar utama + pengajar lain.
        $model->syncTeachers(filled($data['teacher_id'] ?? null) ? (int) $data['teacher_id'] : null, $data['co_teacher_ids'] ?? []);
    }

    protected function formRules(): array
    {
        return ClassroomRequest::rulesFor();
    }

    protected function labels(): array
    {
        return ['batch_id' => __('angkatan'), 'language_id' => __('bahasa'), 'name' => __('nama kelas'), 'teacher_id' => __('pengajar'), 'co_teacher_ids' => __('pengajar lain'), 'location_id' => __('lokasi')];
    }

    protected function deleteBlockedReason(Model $model): ?string
    {
        return $model->participants()->exists() ? __('Kelas masih memiliki peserta.') : null;
    }

    public function with(): array
    {
        return [
            'classrooms' => Classroom::query()
                ->with(['language', 'teacher', 'teachers', 'location', 'batch'])
                ->withCount('participants')
                ->when($this->batch, fn ($query) => $query->where('batch_id', $this->batch))
                ->when($this->search, fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
                ->orderBy('name')
                ->paginate(20),
            'batches' => Batch::query()->orderByDesc('start_date')->get(),
            'languages' => Language::query()->orderBy('name')->get(),
            'teachers' => User::query()->role(Role::Teacher->value)->active()->orderBy('name')->get(),
            'locations' => Location::query()->where('type', LocationType::Classroom)->orderBy('name')->get(),
        ];
    }
}; ?>

<div>
    <x-page-header :title="__('Kelas')" :subtitle="__('Kelas per angkatan dan bahasa, beserta pengajar dan lokasinya.')">
        <x-slot:actions>
            @can('participant.manage')
                <flux:button icon="arrows-right-left" :href="route('master.participants', ['status' => 'no_class'])" wire:navigate>{{ __('Bagi peserta ke kelas') }}</flux:button>
            @endcan
            <flux:button variant="primary" icon="plus" wire:click="create">{{ __('Kelas baru') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex flex-col gap-2 sm:flex-row">
        <flux:select wire:model.live="batch" class="sm:max-w-xs">
            <flux:select.option value="">{{ __('Semua angkatan') }}</flux:select.option>
            @foreach ($batches as $b)
                <flux:select.option :value="$b->id">{{ $b->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:input wire:model.live.debounce.400ms="search" icon="magnifying-glass" :placeholder="__('Cari kelas…')" class="sm:max-w-xs" />
    </div>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($classrooms as $classroom)
            <x-card wire:key="class-{{ $classroom->id }}">
                <div class="flex items-start justify-between gap-2">
                    <a href="{{ route('master.classrooms.show', $classroom) }}" wire:navigate class="min-w-0">
                        <p class="text-sm text-hutan/60 dark:text-santan/60">{{ $classroom->language->flag() }} {{ __($classroom->language->name) }} · {{ $classroom->batch->name }}</p>
                        <p class="font-display text-lg font-bold hover:text-woka">{{ $classroom->label() }}</p>
                    </a>
                    <div class="flex shrink-0">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $classroom->id }})" :aria-label="__('Ubah')" />
                        <x-confirm-button action="delete({{ $classroom->id }})" :title="__('Hapus kelas :name?', ['name' => $classroom->name])" />
                    </div>
                </div>
                <dl class="mt-3 space-y-1 text-sm">
                    <div class="flex justify-between gap-2"><dt class="shrink-0 text-hutan/60 dark:text-santan/60">{{ __('Pengajar') }}</dt><dd class="truncate font-semibold">{{ $classroom->teacher?->name ?? __('Belum ditentukan') }}</dd></div>
                    @php($others = $classroom->teachers->where('id', '!=', $classroom->teacher_id))
                    @if ($others->isNotEmpty())
                        <div class="flex justify-between gap-2"><dt class="shrink-0 text-hutan/60 dark:text-santan/60">{{ __('Pengajar lain') }}</dt><dd class="min-w-0 text-end">{{ $others->pluck('name')->join(', ') }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-2"><dt class="shrink-0 text-hutan/60 dark:text-santan/60">{{ __('Lokasi') }}</dt><dd class="truncate">{{ $classroom->location?->name ?? '–' }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="shrink-0 text-hutan/60 dark:text-santan/60">{{ __('Peserta') }}</dt><dd class="font-semibold">{{ $classroom->participants_count }}</dd></div>
                </dl>
            </x-card>
        @empty
            <x-empty-state class="sm:col-span-2 lg:col-span-3" icon="building-library" :title="__('Belum ada kelas')" />
        @endforelse
    </div>
    <div class="mt-4">{{ $classrooms->links() }}</div>

    <flux:modal wire:model.self="showForm" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Ubah kelas') : __('Kelas baru') }}</flux:heading>
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:select wire:model="form.batch_id" :label="__('Angkatan')" required>
                    @foreach ($batches as $b)
                        <flux:select.option :value="$b->id">{{ $b->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="form.language_id" :label="__('Bahasa')" required>
                    @foreach ($languages as $language)
                        <flux:select.option :value="$language->id">{{ __($language->name) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.name" :label="__('Nama kelas')" :placeholder="__('Kelas Inggris A')" required />
                <flux:input wire:model="form.level" :label="__('Level')" :placeholder="__('Dasar / HSK 1 / A1')" />
                <flux:select wire:model="form.teacher_id" :label="__('Pengajar utama')">
                    <flux:select.option value="">{{ __('– Belum ditentukan –') }}</flux:select.option>
                    @foreach ($teachers as $teacher)
                        <flux:select.option :value="$teacher->id">{{ $teacher->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="sm:col-span-2">
                    <flux:checkbox.group wire:model="form.co_teacher_ids" :label="__('Pengajar lain (tim pengajar)')" :description="__('Semua pengajar kelas punya akses yang sama: sesi, penilaian, tugas, quiz. Peserta memberi rating ke tiap pengajar.')">
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($teachers as $teacher)
                                <flux:checkbox :value="(string) $teacher->id" :label="$teacher->name" />
                            @endforeach
                        </div>
                    </flux:checkbox.group>
                    <flux:error name="form.co_teacher_ids" />
                </div>
                <flux:select wire:model="form.location_id" :label="__('Lokasi kelas')">
                    <flux:select.option value="">{{ __('– Pilih lokasi –') }}</flux:select.option>
                    @foreach ($locations as $location)
                        <flux:select.option :value="$location->id">{{ $location->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
