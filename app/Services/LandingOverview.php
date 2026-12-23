<?php

namespace App\Services;

use App\Enums\SessionStatus;
use App\Models\Batch;
use App\Models\Classroom;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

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
        return $this->summary()
            ->whereHas('batch', fn (Builder $query) => $query->where('is_active', true)->whereDate('end_date', '>=', today()))
            ->orderBy(Batch::query()->select('start_date')->whereColumn('batches.id', 'classrooms.batch_id'))
            ->orderBy('name')
            ->get();
    }

    /**
     * Kelas dari angkatan yang paling akhir selesai; ditampilkan saat tidak ada kelas berjalan.
     *
     * @return Collection<int, Classroom>
     */
    public function lastFinished(): Collection
    {
        $batch = Batch::query()->has('classrooms')->whereDate('end_date', '<', today())->orderByDesc('end_date')->first();

        return $this->summary()->where('batch_id', $batch?->id)->orderBy('name')->get();
    }

    /** @return Builder<Classroom> */
    private function summary(): Builder
    {
        $completed = fn (Builder $query) => $query->where('status', SessionStatus::Completed);

        return Classroom::query()
            ->with(['batch', 'language'])
            ->withCount([
                'participants' => fn (Builder $query) => $query->where('is_active', true),
                'sessions as completed_sessions_count' => $completed,
                'sessions as study_days_count' => fn (Builder $query) => $completed($query)->select(DB::raw('count(distinct date)')),
            ]);
    }
}
