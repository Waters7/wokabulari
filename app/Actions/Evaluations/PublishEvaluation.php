<?php

namespace App\Actions\Evaluations;

use App\Enums\PublishStatus;
use App\Models\ProgramEvaluation;
use App\Models\User;
use App\Notifications\EvaluationAssignedNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Terbitkan, tutup, dan kirim pemberitahuan/pengingat survei.
 */
class PublishEvaluation
{
    /** @return int jumlah responden yang diberi tahu sekarang (0 bila survei terjadwal) */
    public function publish(ProgramEvaluation $evaluation, User $actor): int
    {
        if ($evaluation->questions()->doesntExist()) {
            throw new InvalidArgumentException(__('Tambahkan minimal satu pertanyaan sebelum menerbitkan.'));
        }

        if ($evaluation->batches()->doesntExist()) {
            throw new InvalidArgumentException(__('Pilih minimal satu angkatan.'));
        }

        if ($evaluation->isClosed()) {
            throw new InvalidArgumentException(__('Tenggat sudah lewat. Perpanjang tenggat dulu.'));
        }

        $evaluation->update(['status' => PublishStatus::Published, 'published_at' => now()]);

        activity('survei')->causedBy($actor)->performedOn($evaluation)->log('Menerbitkan survei');

        return $evaluation->hasStarted() ? $this->notify($evaluation) : 0;
    }

    /** Tutup sebelum tenggat. */
    public function close(ProgramEvaluation $evaluation, User $actor): void
    {
        $evaluation->update(['closes_at' => now()]);

        activity('survei')->causedBy($actor)->performedOn($evaluation)->log('Menutup survei');
    }

    /** Beri tahu semua responden (sekali). */
    public function notify(ProgramEvaluation $evaluation): int
    {
        if ($evaluation->notified_at) {
            return 0;
        }

        $respondents = $evaluation->respondents();
        Notification::send($respondents, new EvaluationAssignedNotification($evaluation));
        $evaluation->forceFill(['notified_at' => now()])->save();

        return $respondents->count();
    }

    /** Jeda minimal antar-pengingat manual agar responden tidak dibanjiri notifikasi. */
    public const MANUAL_REMINDER_COOLDOWN_MINUTES = 60;

    /** Pengingat manual dari halaman pengisian, ke yang belum mengisi saja. @return int jumlah yang diingatkan */
    public function remindPending(ProgramEvaluation $evaluation, User $actor): int
    {
        if (! $evaluation->isOpen()) {
            throw new InvalidArgumentException(__('Survei tidak sedang berjalan.'));
        }

        if (! Cache::add('evaluation-remind:'.$evaluation->id, now()->timestamp, now()->addMinutes(self::MANUAL_REMINDER_COOLDOWN_MINUTES))) {
            throw new InvalidArgumentException(__('Pengingat baru saja dikirim. Coba lagi dalam 1 jam.'));
        }

        $pending = $evaluation->respondents()->reject(fn (User $user) => $evaluation->hasResponded($user))->values();
        Notification::send($pending, new EvaluationAssignedNotification($evaluation, reminder: true));

        activity('survei')->causedBy($actor)->performedOn($evaluation)->withProperties(['jumlah' => $pending->count()])->log('Mengirim pengingat survei');

        return $pending->count();
    }

    /** Ingatkan responden yang belum mengisi (sekali per tenggat). */
    public function remind(ProgramEvaluation $evaluation): int
    {
        if ($evaluation->reminded_at) {
            return 0;
        }

        $pending = $evaluation->respondents()->reject(fn (User $user) => $evaluation->hasResponded($user))->values();
        Notification::send($pending, new EvaluationAssignedNotification($evaluation, reminder: true));
        $evaluation->forceFill(['reminded_at' => now()])->save();

        return $pending->count();
    }
}
