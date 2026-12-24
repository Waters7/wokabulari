<?php

namespace App\Services;

use App\Actions\Batches\ArchiveBatch;
use App\Enums\AttemptStatus;
use App\Enums\ExitPermitStatus;
use App\Enums\PublishStatus;
use App\Enums\ReviewStatus;
use App\Enums\SessionStatus;
use App\Enums\SubmissionStatus;
use App\Models\Assessment;
use App\Models\AssignmentSubmission;
use App\Models\Batch;
use App\Models\DormExitPermit;
use App\Models\HealthReport;
use App\Models\LateAttendanceRequest;
use App\Models\LearningSession;
use App\Models\LeaveRequest;
use App\Models\QuizAttempt;
use Illuminate\Database\Eloquent\Builder;

/**
 * Hal yang masih terbuka di sebuah angkatan, ditampilkan sebelum angkatan diarsipkan.
 * Hanya jumlah; tidak ada yang diubah di sini.
 */
class BatchChecklist
{
    public function __construct(protected ArchiveBatch $archive) {}

    /** @return list<array{label: string, count: int}> hanya yang jumlahnya lebih dari nol */
    public function open(Batch $batch): array
    {
        $inBatch = fn (Builder $query) => $query->where('batch_id', $batch->id);

        $rows = [
            [__('Sesi yang belum selesai'), LearningSession::query()->whereIn('status', [SessionStatus::Scheduled, SessionStatus::Ongoing])->whereHas('classroom', $inBatch)],
            [__('Izin/sakit menunggu persetujuan'), LeaveRequest::query()->where('status', ReviewStatus::Pending)->whereHas('user.classrooms', $inBatch)],
            [__('Absen terlambat menunggu persetujuan'), LateAttendanceRequest::query()->pending()->whereHas('user.classrooms', $inBatch)],
            [__('Penilaian periodik masih draf'), Assessment::query()->where('status', PublishStatus::Draft)->whereHas('classroom', $inBatch)],
            [__('Jawaban quiz belum selesai dinilai'), QuizAttempt::query()->whereIn('status', [AttemptStatus::InProgress, AttemptStatus::Submitted, AttemptStatus::NeedsGrading])->whereHas('quiz.classroom', $inBatch)],
            [__('Tugas belum dinilai'), AssignmentSubmission::query()->whereIn('status', [SubmissionStatus::Submitted, SubmissionStatus::Late])->whereHas('assignment.classroom', $inBatch)],
            [__('Izin keluar asrama belum selesai'), DormExitPermit::query()->whereIn('status', [ExitPermitStatus::Submitted, ExitPermitStatus::GuardianApproved, ExitPermitStatus::Approved, ExitPermitStatus::Out])->whereHas('user.classrooms', $inBatch)],
            [__('Laporan sakit belum ditutup'), HealthReport::query()->open()->whereHas('user.classrooms', $inBatch)],
        ];

        return array_values(array_filter(
            array_map(fn (array $row) => ['label' => $row[0], 'count' => $row[1]->count()], $rows),
            fn (array $row) => $row['count'] > 0,
        ));
    }

    /** Peserta angkatan ini yang masih tercatat menempati kamar. */
    public function residents(Batch $batch): int
    {
        return $this->archive->residents($batch)->count();
    }
}
