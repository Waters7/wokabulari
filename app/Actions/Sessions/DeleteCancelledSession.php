<?php

namespace App\Actions\Sessions;

use App\Enums\SessionStatus;
use App\Models\Assignment;
use App\Models\LearningSession;
use App\Models\Quiz;
use InvalidArgumentException;

/**
 * Hapus sesi yang sudah dibatalkan agar jadwal rapi. Soft delete (masih bisa dipulihkan, tercatat di log aktivitas).
 * Ditolak bila sesi masih punya data, supaya materi, quiz, tugas, presensi, atau nilai tidak kehilangan sesinya.
 */
class DeleteCancelledSession
{
    public function handle(LearningSession $session): void
    {
        if ($session->status !== SessionStatus::Cancelled) {
            throw new InvalidArgumentException(__('Hanya sesi yang dibatalkan yang bisa dihapus. Batalkan sesinya dulu.'));
        }

        $attached = array_keys(array_filter([
            'presensi' => $session->attendances()->exists(),
            'materi' => $session->materials()->exists(),
            'quiz' => Quiz::query()->where('learning_session_id', $session->id)->exists(),
            'tugas' => Assignment::query()->where('learning_session_id', $session->id)->exists(),
            'komponen nilai' => $session->components()->exists(),
            'dokumentasi' => $session->documentations()->exists(),
            'catatan' => $session->notes()->exists(),
        ]));

        if ($attached !== []) {
            throw new InvalidArgumentException(__('Sesi ini masih berisi :value. Pindahkan atau hapus dulu, lalu hapus sesinya.', ['value' => implode(', ', $attached)]));
        }

        $session->delete();
    }
}
