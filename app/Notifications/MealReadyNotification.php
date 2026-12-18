<?php

namespace App\Notifications;

use App\Models\MealDelivery;
use Illuminate\Support\Str;

/**
 * Makanan siap diambil: jam dan tempat dari input tim konsumsi.
 */
class MealReadyNotification extends WokabulariNotification
{
    public function __construct(public MealDelivery $delivery)
    {
        $this->icon = $delivery->schedule->meal_type->icon();
        $this->level = 'success';
    }

    public function title(): string
    {
        return __(':this siap diambil', ['this' => $this->delivery->schedule->meal_type->label()]);
    }

    public function body(): string
    {
        $schedule = $this->delivery->schedule;

        return __('Mulai :ready_at WITA di :location (s.d. :ends_at). Menu: :value', ['ready_at' => jam($this->delivery->ready_at), 'location' => $this->delivery->location, 'ends_at' => jam($schedule->ends_at), 'value' => Str::limit(preg_replace('/\s*\R\s*/', ', ', $this->delivery->menu), 90)]);
    }

    public function url(): ?string
    {
        return route('meals.index');
    }
}
