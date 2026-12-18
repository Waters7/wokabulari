<?php

namespace App\Notifications;

use App\Models\GamificationRule;

/**
 * Pengajar mengajukan komponen poin tambahan; admin perlu meninjau.
 */
class PointComponentProposedNotification extends WokabulariNotification
{
    public function __construct(public GamificationRule $component)
    {
        $this->icon = 'sparkles';
        $this->level = 'warning';
    }

    public function title(): string
    {
        return __('Pengajuan komponen poin: :this', ['this' => $this->component->name]);
    }

    public function body(): string
    {
        return __(':value mengajukan :points_label poin (:this). Tinjau di Komponen Poin.', ['value' => ($this->component->proposer?->name ?? __('Pengajar')), 'points_label' => $this->component->pointsLabel(), 'this' => $this->component->category->label()]);
    }

    public function url(): ?string
    {
        return route('master.point-components');
    }
}
