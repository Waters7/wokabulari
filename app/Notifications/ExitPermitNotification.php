<?php

namespace App\Notifications;

use App\Models\DormExitPermit;
use Illuminate\Support\Facades\Route;

/**
 * Notifikasi alur izin keluar asrama. $event: guardian_needed, review_needed, approved, rejected,
 * guardian_info, late, returned.
 */
class ExitPermitNotification extends WokabulariNotification
{
    public function __construct(public DormExitPermit $permit, public string $event)
    {
        $this->icon = 'arrow-right-start-on-rectangle';
        $this->level = match ($event) {
            'approved', 'returned' => 'success',
            'rejected', 'late' => 'danger',
            default => 'warning',
        };
        // Persetujuan wali & keterlambatan dikirim juga lewat WhatsApp.
        $this->viaWhatsApp = in_array($event, ['guardian_needed', 'late', 'guardian_info'], true);
    }

    public function title(): string
    {
        $name = $this->permit->user->name;

        return match ($this->event) {
            'guardian_needed' => __('Persetujuan izin keluar :name', ['name' => $name]),
            'review_needed' => __('Izin keluar baru: :name', ['name' => $name]),
            'approved' => __('Izin keluar disetujui'),
            'rejected' => __('Izin keluar ditolak'),
            'guardian_info' => __('Izin keluar :name :value', ['name' => $name, 'value' => ($this->permit->status->value === 'rejected' ? 'ditolak' : 'disetujui')]),
            'late' => __(':name terlambat kembali ke asrama', ['name' => $name]),
            'returned' => __(':name sudah kembali ke asrama', ['name' => $name]),
            default => __('Izin keluar asrama'),
        };
    }

    public function body(): string
    {
        $permit = $this->permit;
        $info = $permit->type->label().' ke '.$permit->destination.' · '.$permit->periodLabel().' WITA';

        return match ($this->event) {
            'guardian_needed' => __(':info. Alasan: :reason. Mohon setujui atau tolak di portal wali.', ['info' => $info, 'reason' => $permit->reason]),
            'approved' => __(':info. Tunjukkan QR izin ke petugas saat keluar dan kembali.:value', ['info' => $info, 'value' => ($permit->approval_note ? " Catatan: {$permit->approval_note}" : '')]),
            'rejected' => __('Alasan: :value', ['value' => ($permit->approval_note ?: $permit->guardian_note ?: '-')]),
            'late' => __('Rencana kembali :planned_return WITA belum tercatat kembali. Tujuan: :destination, kontak :contact_phone.', ['planned_return' => tanggal_jam($permit->planned_return), 'destination' => $permit->destination, 'contact_phone' => $permit->contact_phone]),
            'returned' => __('Tercatat kembali pukul :actual_return WITA.', ['actual_return' => jam($permit->actual_return)]),
            default => $info,
        };
    }

    public function url(): ?string
    {
        $route = match ($this->event) {
            'guardian_needed', 'guardian_info' => 'guardian.approvals',
            'review_needed', 'late' => 'dorm.manage.exits',
            default => 'dorm.exit.index',
        };

        return Route::has($route) ? route($route) : null;
    }
}
