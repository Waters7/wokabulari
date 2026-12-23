<?php

namespace App\Services;

use App\Enums\SessionStatus;
use App\Models\Batch;
use App\Models\Classroom;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Info kelas untuk halaman depan. Dilihat umum: hanya jumlah, tanpa nama peserta atau pengajar.
 */
class LandingOverview
{
    /**
     * Kelas angkatan aktif yang sedang berjalan atau akan dimulai, yang mulai lebih dulu di atas.
     *
     * @return Collection<int, Classroom>
     */
    public function classrooms(): Collection
    {
        return Classroom::query()
            ->with(['batch', 'language'])
            ->withCount([
                'participants' => fn (Builder $query) => $query->where('is_active', true),
                'sessions as completed_sessions_count' => fn (Builder $query) => $query->where('status', SessionStatus::Completed),
            ])
            ->whereHas('batch', fn (Builder $query) => $query->where('is_active', true)->whereDate('end_date', '>=', today()))
            ->orderBy(Batch::query()->select('start_date')->whereColumn('batches.id', 'classrooms.batch_id'))
            ->orderBy('name')
            ->get();
    }

    /** Kelas yang paling akhir selesai; ditampilkan saat tidak ada kelas berjalan. */
    public function lastFinished(): ?Classroom
    {
        return Classroom::query()
            ->with(['batch', 'language'])
            ->whereHas('batch', fn (Builder $query) => $query->whereDate('end_date', '<', today()))
            ->orderByDesc(Batch::query()->select('end_date')->whereColumn('batches.id', 'classrooms.batch_id'))
            ->first();
    }
}
