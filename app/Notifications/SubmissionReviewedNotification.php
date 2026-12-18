<?php

namespace App\Notifications;

use App\Enums\SubmissionStatus;
use App\Models\AssignmentSubmission;

class SubmissionReviewedNotification extends WokabulariNotification
{
    public function __construct(public AssignmentSubmission $submission)
    {
        $revision = $submission->status === SubmissionStatus::RevisionRequested;
        $this->icon = $revision ? 'arrow-path' : 'check-badge';
        $this->level = $revision ? 'warning' : 'success';
    }

    public function title(): string
    {
        return $this->submission->status === SubmissionStatus::RevisionRequested
            ? __('Tugas perlu revisi')
            : __('Tugas sudah dinilai');
    }

    public function body(): string
    {
        $assignment = $this->submission->assignment;

        return $this->submission->status === SubmissionStatus::RevisionRequested
            ? __(':assignment: pengajar meminta perbaikan. Cek catatannya.', ['assignment' => $assignment->title])
            : __(':value:count dari :max_score.', ['value' => "{$assignment->title}: nilai ", 'count' => angka($this->submission->final_score, 1), 'max_score' => angka($assignment->max_score)]);
    }

    public function url(): ?string
    {
        return route('assignments.show', $this->submission->assignment_id);
    }
}
