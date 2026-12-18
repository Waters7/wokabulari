<?php

namespace App\Notifications;

use App\Models\Level;
use Illuminate\Support\Facades\Route;

class LevelUpNotification extends WokabulariNotification
{
    protected string $icon = 'sparkles';

    protected string $level = 'success';

    public function __construct(public Level $newLevel) {}

    public function title(): string
    {
        return __('Naik level: :this!', ['this' => $this->newLevel->name]);
    }

    public function body(): string
    {
        return __('Kamu sudah mencapai level :this (:min_points poin). Torang Go Global!', ['this' => $this->newLevel->name, 'min_points' => angka($this->newLevel->min_points)]);
    }

    public function url(): ?string
    {
        return Route::has('points.index') ? route('points.index') : null;
    }
}
