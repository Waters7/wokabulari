<?php

namespace App\Actions\Batches;

use App\Enums\DormAttendanceStatus;
use App\Models\Batch;
use App\Models\DormAttendance;
use App\Models\DormRoomAssignment;
use App\Models\SessionAttendanceCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Arsipkan angkatan yang sudah selesai. Tidak ada data kegiatan yang dihapus dan akun peserta tetap aktif,
 * supaya nilai, absen, dan laporan lama tetap bisa dibuka. Yang berubah hanya hal yang masih "berjalan":
 * peserta dicatat keluar kamar (kamar kosong untuk angkatan berikutnya, pengingat malam berhenti) dan kode sesi ditutup.
 */
class ArchiveBatch
{
    /**
     * @param  CarbonInterface|string|null  $leftDormOn  tanggal peserta meninggalkan asrama (bawaan: hari terakhir angkatan)
     * @return array{rooms: int, nights: int} jumlah penghuni yang dicatat keluar dan catatan malam otomatis yang dihapus
     */
    public function handle(Batch $batch, User $actor, CarbonInterface|string|null $leftDormOn = null): array
    {
        if ($batch->isArchived()) {
            throw new InvalidArgumentException(__('Angkatan ini sudah diarsipkan.'));
        }

        $date = CarbonImmutable::parse($leftDormOn ?? $batch->end_date)->startOfDay();

        if ($date->isFuture()) {
            throw new InvalidArgumentException(__('Tanggal keluar asrama tidak boleh setelah hari ini.'));
        }

        return DB::transaction(function () use ($batch, $actor, $date) {
            $residents = array_values(array_map('intval', $this->residents($batch)->pluck('user_id')->all()));
            // Malam sejak tanggal keluar yang ditutup otomatis oleh sistem, padahal penghuninya sudah pulang.
            $nights = $this->emptyNights($residents, $date)->delete();
            $rooms = $this->residents($batch)->update(['check_out_date' => $date->toDateString()]);

            SessionAttendanceCode::query()->where('is_active', true)
                ->whereHas('session.classroom', fn (Builder $query) => $query->where('batch_id', $batch->id))
                ->update(['is_active' => false]);

            $batch->update(['is_active' => false]);

            activity('angkatan')->causedBy($actor)->performedOn($batch)
                ->withProperties(['keluar_asrama' => $date->toDateString(), 'penghuni' => $rooms, 'catatan_malam_dihapus' => $nights])
                ->log('Mengarsipkan angkatan');

            return ['rooms' => $rooms, 'nights' => $nights];
        });
    }

    /**
     * Penempatan kamar yang belum ditutup milik peserta angkatan ini, kecuali yang juga ikut angkatan lain yang aktif.
     *
     * @return Builder<DormRoomAssignment>
     */
    public function residents(Batch $batch): Builder
    {
        return DormRoomAssignment::query()->whereNull('check_out_date')
            ->whereHas('user.classrooms', fn (Builder $query) => $query->where('batch_id', $batch->id))
            ->whereDoesntHave('user.classrooms.batch', fn (Builder $query) => $query->where('is_active', true)->whereKeyNot($batch->id));
    }

    /**
     * Catatan malam yang dibuat sistem: tanpa absen dan tanpa konfirmasi petugas. Izin dan sakit hanya yang
     * berasal dari penutupan malam otomatis; catatan dari laporan sakit peserta tetap disimpan.
     *
     * @param  list<int>  $userIds
     * @return Builder<DormAttendance>
     */
    public function emptyNights(array $userIds, CarbonInterface $from): Builder
    {
        return DormAttendance::query()->whereIn('user_id', $userIds)
            ->whereDate('date', '>=', $from->toDateString())
            ->where(fn (Builder $query) => $query->where('status', DormAttendanceStatus::NotPresent)
                ->orWhere(fn (Builder $closed) => $closed->whereIn('status', [DormAttendanceStatus::OnLeave, DormAttendanceStatus::SickInRoom])->where('note', 'Ditutup otomatis')))
            ->whereNull('checked_in_at')->whereNull('confirmed_by');
    }
}
