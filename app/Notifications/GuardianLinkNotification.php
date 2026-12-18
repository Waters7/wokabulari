<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Hubungan wali–peserta: menunggu verifikasi (ke admin), diverifikasi/ditolak (ke wali).
 */
class GuardianLinkNotification extends WokabulariNotification
{
    public function __construct(public User $participant, public string $event, public ?User $guardian = null)
    {
        $this->icon = 'link';
        $this->level = match ($event) {
            'verified' => 'success',
            'rejected' => 'danger',
            default => 'info',
        };
        $this->viaWhatsApp = $event === 'verified';
    }

    public function title(): string
    {
        return match ($this->event) {
            'pending' => __('Verifikasi wali: :this', ['this' => $this->participant->name]),
            'verified' => __('Akun wali terhubung dengan :this', ['this' => $this->participant->name]),
            default => __('Penautan wali ditolak'),
        };
    }

    public function body(): string
    {
        return match ($this->event) {
            'pending' => __(':value (:value_2) minta ditautkan. Mohon periksa dan verifikasi.', ['value' => ($this->guardian?->name ?? __('Seorang wali')), 'value_2' => ($this->guardian?->phone ?? '-')]),
            'verified' => 'Bapak/Ibu sekarang bisa melihat kehadiran, nilai, dan kabar '.$this->participant->name.'.',
            default => __('Penautan dengan :this tidak disetujui panitia. Hubungi admin program bila ada pertanyaan.', ['this' => $this->participant->name]),
        };
    }

    public function url(): ?string
    {
        $route = $this->event === 'pending' ? 'master.guardians' : 'dashboard';

        return Route::has($route) ? route($route) : null;
    }
}
