<?php

namespace App\Enums;

enum SpecialMealStatus: string
{
    case Pending = 'pending';
    case Prepared = 'prepared';
    case Delivered = 'delivered';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Menunggu'),
            self::Prepared => __('Disiapkan'),
            self::Delivered => __('Sudah diantar'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Prepared => 'blue',
            self::Delivered => 'green',
        };
    }
}
