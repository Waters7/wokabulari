<?php

namespace App\Support;

use App\Models\Batch;
use App\Models\Classroom;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Pilihan angkatan di halaman daftar: angkatan aktif (bawaan) atau salah satu arsip.
 * Angkatan yang diarsipkan (is_active = false) tetap bisa dibuka, tetapi hanya untuk dibaca.
 */
final class BatchArchive
{
    /** @var Collection<int, Batch> arsip yang kelasnya boleh dibuka pengguna, terbaru di atas */
    public readonly Collection $finished;

    /** Arsip yang sedang dibuka; null berarti angkatan aktif. */
    public readonly ?Batch $selected;

    public function __construct(User $user, ?int $batchId)
    {
        $this->finished = Batch::query()->archived()
            ->whereIn('id', Classroom::query()->managedBy($user)->select('batch_id'))
            ->orderByDesc('end_date')->get();
        $this->selected = $this->finished->firstWhere('id', $batchId);
    }

    /**
     * Angkatan yang dibuka pertama kali: pilihan di alamat, angkatan milik kelas di alamat,
     * lalu angkatan aktif. Bila tidak ada angkatan aktif, arsip terakhir supaya halaman tidak kosong.
     */
    public static function resolve(?int $batchId, ?int $classroomId = null): ?int
    {
        $batch = $batchId ? Batch::query()->find($batchId) : null;
        $batch ??= $classroomId ? Classroom::query()->find($classroomId)?->batch : null;
        $batch ??= Batch::latestShown();

        return $batch?->isArchived() ? $batch->id : null;
    }

    /** Tanggal awal halaman: hari ini, atau hari terakhir angkatan itu bila sudah lewat. */
    public static function startDate(?int $batchId): CarbonImmutable
    {
        $end = $batchId ? Batch::query()->find($batchId)?->end_date : null;

        return $end ? CarbonImmutable::parse($end)->min(today()) : CarbonImmutable::today();
    }
}
