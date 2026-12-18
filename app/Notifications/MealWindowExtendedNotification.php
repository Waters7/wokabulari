<?php

namespace App\Notifications;

use App\Models\MealSchedule;

/**
 * Waktu ambil & tanda terima konsumsi diperpanjang (mis. makanan terlambat).
 */
class MealWindowExtendedNotification extends WokabulariNotification
{
    public function __construct(public MealSchedule $schedule)
    {
        $this->icon = $schedule->meal_type->icon();
        $this->level = 'info';
    }

    public function title(): string
    {
        return __(':this: waktu ambil diperpanjang', ['this' => $this->schedule->meal_type->label()]);
    }

    public function body(): string
    {
        return __('Bisa diambil dan ditandatangani sampai :ends_at WITA:value.', ['ends_at' => jam($this->schedule->ends_at), 'value' => ($this->schedule->late_note ? ' ('.$this->schedule->late_note.')' : '')]);
    }

    public function url(): ?string
    {
        return route('meals.index');
    }
}
