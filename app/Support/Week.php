<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Carbon\WeekDay;

/**
 * Minggu kalender Senin–Minggu untuk mengelompokkan daftar,
 * mis. "Minggu ini · 14–20 Des" atau "30 Nov – 6 Des".
 */
final class Week
{
    public static function start(CarbonInterface $date): CarbonInterface
    {
        return $date->copy()->startOfWeek(WeekDay::Monday)->startOfDay();
    }

    public static function label(CarbonInterface $date, ?CarbonInterface $today = null): string
    {
        $start = self::start($date);
        $end = $start->copy()->addDays(6);
        $today ??= now();

        $range = $start->month === $end->month
            ? $start->format('j').'–'.tanggal($end, 'j M')
            : tanggal($start, 'j M').' – '.tanggal($end, 'j M');

        if ($end->year !== $today->year) {
            $range .= ' '.$end->year;
        }

        $relative = match ((int) round(self::start($today)->diffInDays($start) / 7)) {
            0 => __('Minggu ini'),
            1 => __('Minggu depan'),
            -1 => __('Minggu lalu'),
            default => null,
        };

        return $relative ? $relative.' · '.$range : $range;
    }
}
