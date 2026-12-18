<?php

namespace App\Enums;

use App\Models\User;

/**
 * Jenis laporan di Pusat Laporan beserta periode dan izin yang dibutuhkan.
 */
enum ReportType: string
{
    case DailyAttendance = 'daily_attendance';
    case SessionAttendance = 'session_attendance';
    case MealReceipts = 'meal_receipts';
    case MealDeliveries = 'meal_deliveries';
    case Scores = 'scores';
    case Teaching = 'teaching';

    public function label(): string
    {
        return match ($this) {
            self::DailyAttendance => __('Absen harian'),
            self::SessionAttendance => __('Absen per sesi'),
            self::MealReceipts => __('Konsumsi diterima'),
            self::MealDeliveries => __('Input konsumsi'),
            self::Scores => __('Rekap nilai'),
            self::Teaching => __('Laporan mengajar'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::DailyAttendance => __('Siapa saja hadir, terlambat, izin, sakit, atau tidak absen.'),
            self::SessionAttendance => __('Kehadiran tiap sesi kelas beserta rincian per peserta.'),
            self::MealReceipts => __('Tanda terima konsumsi peserta & tim penerima, per jadwal dan per penerima, beserta alasan yang tidak menerima. PDF tanda terima memuat tanda tangan.'),
            self::MealDeliveries => __('Makanan yang diinput tim konsumsi per vendor (dasar pembayaran vendor).'),
            self::Scores => __('Rata-rata nilai sesi, tugas, quiz, dan penilaian periodik per peserta.'),
            self::Teaching => __('Kehadiran & jam mengajar tiap pengajar. Hadir bila pengajar membuat kode sesi dan ada peserta yang hadir.'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::DailyAttendance => 'camera',
            self::SessionAttendance => 'qr-code',
            self::MealReceipts => 'pencil',
            self::MealDeliveries => 'truck',
            self::Scores => 'chart-bar',
            self::Teaching => 'presentation-chart-bar',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::DailyAttendance, self::SessionAttendance => 'green',
            self::MealReceipts, self::MealDeliveries => 'orange',
            self::Scores => 'sky',
            self::Teaching => 'indigo',
        };
    }

    /** @return list<ReportPeriod> */
    public function periods(): array
    {
        return $this === self::Scores
            ? [ReportPeriod::Weekly, ReportPeriod::Monthly, ReportPeriod::Range]
            : [ReportPeriod::Daily, ReportPeriod::Weekly, ReportPeriod::Monthly, ReportPeriod::Range];
    }

    /** Awalan nama lembar di unduhan "semua laporan" (nama lembar Excel maks. 31 karakter). */
    public function shortLabel(): string
    {
        return match ($this) {
            self::DailyAttendance => __('Harian'),
            self::SessionAttendance => __('Sesi'),
            self::MealReceipts => __('Konsumsi'),
            self::MealDeliveries => __('Input'),
            self::Scores => __('Nilai'),
            self::Teaching => __('Mengajar'),
        };
    }

    /** Data peserta per kelas: pimpinan & admin program; data konsumsi: juga tim konsumsi. */
    public function allows(User $user): bool
    {
        return match ($this) {
            self::MealReceipts, self::MealDeliveries => $user->can('meal.monitor') || $user->can('attendance.view-all'),
            default => $user->can('attendance.view-all'),
        };
    }

    /** @return list<self> */
    public static function for(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $type) => $type->allows($user)));
    }
}
