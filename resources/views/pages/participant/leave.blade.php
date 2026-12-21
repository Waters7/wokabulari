<?php

use App\Enums\LeaveType;
use App\Enums\ReviewStatus;
use App\Http\Requests\LeaveRequestRequest;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\LeaveRequestSubmitted;
use App\Services\ImageService;
use Flux\Flux;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Izin / sakit')] class extends Component {
    use WithFileUploads;

    public bool $showForm = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public $attachment = null;

    public function create(): void
    {
        $this->authorize('create', LeaveRequest::class);
        $this->resetErrorBag();
        $this->form = ['type' => LeaveType::Excused->value, 'date_from' => today()->toDateString(), 'date_to' => today()->toDateString(), 'reason' => ''];
        $this->attachment = null;
        $this->showForm = true;
    }

    public function save(ImageService $images): void
    {
        $this->authorize('create', LeaveRequest::class);
        $this->resetErrorBag();

        $validator = Validator::make(array_merge($this->form, ['attachment' => $this->attachment]), LeaveRequestRequest::rulesFor(), [], ['type' => __('jenis'), 'date_from' => __('tanggal mulai'), 'date_to' => __('tanggal selesai'), 'reason' => __('alasan'), 'attachment' => __('lampiran')]);
        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn ($m, $k) => [$k === 'attachment' ? 'attachment' : 'form.'.$k => $m])->all());
        }

        $data = $validator->validated();
        $path = null;
        if ($this->attachment) {
            $path = str_starts_with((string) $this->attachment->getMimeType(), 'image/')
                ? $images->storeUpload($this->attachment, 'leave-attachments')
                : $this->attachment->storeAs('leave-attachments', Str::uuid().'.pdf', 'private');
        }

        $leave = auth()->user()->leaveRequests()->create([
            'type' => $data['type'],
            'date_from' => $data['date_from'],
            'date_to' => $data['date_to'],
            'reason' => $data['reason'],
            'attachment_path' => $path,
            'status' => ReviewStatus::Pending,
        ]);

        // Kabari pengajar kelas peserta.
        $classroomIds = auth()->user()->classrooms()->pluck('classrooms.id');
        Notification::send(User::query()->whereHas('teachingClassrooms', fn ($c) => $c->whereIn('classrooms.id', $classroomIds))->get(), new LeaveRequestSubmitted($leave));

        $this->showForm = false;
        Flux::toast(variant: 'success', text: __('Pengajuan terkirim. Semoga urusanmu lancar!'));
    }

    public function cancel(int $id): void
    {
        $leave = auth()->user()->leaveRequests()->findOrFail($id);
        $this->authorize('delete', $leave);
        $leave->delete();
        Flux::toast(text: __('Pengajuan dibatalkan.'));
    }

    public function with(): array
    {
        return [
            'leaves' => auth()->user()->leaveRequests()->with('reviewer')->latest()->get(),
            'types' => LeaveType::cases(),
        ];
    }
}; ?>

<div class="mx-auto max-w-2xl">
    <x-page-header :title="__('Izin / sakit')" :subtitle="__('Ajukan izin atau sakit kelas. Disetujui pengajar atau admin program.')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="create">{{ __('Ajukan') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="space-y-2">
        @forelse ($leaves as $leave)
            <x-card wire:key="lv-{{ $leave->id }}">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-status-badge :status="$leave->type" />
                            <x-status-badge :status="$leave->status" />
                        </div>
                        <p class="mt-1 font-semibold">{{ $leave->periodLabel() }} <span class="font-normal text-hutan/60 dark:text-santan/60">{{ jumlah('(:day_count hari)', $leave->dayCount(), ['day_count' => $leave->dayCount()]) }}</span></p>
                        <p class="text-sm">{{ $leave->reason }}</p>
                        @if ($leave->review_note)
                            <p class="mt-1 text-xs text-hutan/60 dark:text-santan/60">{{ __('Catatan :name: :review_note', ['name' => $leave->reviewer?->name, 'review_note' => $leave->review_note]) }}</p>
                        @endif
                    </div>
                    @if ($leave->status === ReviewStatus::Pending)
                        <x-confirm-button action="cancel({{ $leave->id }})" icon="x-mark" :title="__('Batalkan pengajuan ini?')" :confirmLabel="__('Batalkan')" />
                    @endif
                </div>
            </x-card>
        @empty
            <x-empty-state icon="document-text" :title="__('Belum ada pengajuan')" />
        @endforelse
    </div>

    <flux:modal wire:model.self="showForm" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ __('Ajukan izin / sakit') }}</flux:heading>
            <flux:radio.group wire:model="form.type" variant="segmented">
                @foreach ($types as $type)
                    <flux:radio :value="$type->value">{{ $type->label() }}</flux:radio>
                @endforeach
            </flux:radio.group>
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input wire:model="form.date_from" type="date" :label="__('Dari')" />
                <flux:input wire:model="form.date_to" type="date" :label="__('Sampai')" />
            </div>
            <flux:textarea wire:model="form.reason" :label="__('Alasan')" rows="3" />
            <div>
                <flux:input type="file" wire:model="attachment" :label="__('Lampiran surat (opsional)')" accept="image/*,application/pdf" :description="__('Foto surat dokter/izin atau PDF, maks. 5 MB.')" />
                <flux:error name="attachment" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Batal') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Kirim') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
