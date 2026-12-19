<?php

namespace App\Notifications;

class RatingReminderNotification extends WokabulariNotification
{
    protected string $icon = 'star';

    protected string $level = 'warning';

    protected bool $viaWhatsApp = true;

    public function __construct(public int $pending) {}

    public function title(): string
    {
        return __('Rating mingguan belum diisi');
    }

    public function body(): string
    {
        return __('Masih ada :count rating vendor/pengajar minggu ini yang belum kamu isi. Hanya 1 menit, bantu kami menjadi lebih baik!', ['count' => $this->pending]);
    }

    public function url(): ?string
    {
        return route('ratings.index');
    }
}
