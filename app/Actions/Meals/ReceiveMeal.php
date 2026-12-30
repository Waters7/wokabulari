<?php

namespace App\Actions\Meals;

use App\Events\MealReceived;
use App\Models\MealReceipt;
use App\Models\MealSchedule;
use App\Models\User;
use App\Services\ImageService;
use App\Services\MealRoster;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Penerimaan makanan dengan tanda tangan wajib (SPEC 3.12).
 * - Peserta: hanya dalam rentang waktu pengambilan, sekali per jadwal.
 * - Diwakilkan: petugas mencatat atas nama peserta (tanda tangan petugas + catatan), sampai akhir hari.
 */
class ReceiveMeal
{
    public function __construct(protected ImageService $images, protected MealRoster $roster) {}

    public function handle(MealSchedule $schedule, User $participant, string $signatureDataUri, ?User $proxy = null, ?string $note = null, ?float $latitude = null, ?float $longitude = null): MealReceipt
    {
        if (! $participant->receivesMeals()) {
            throw new InvalidArgumentException(__('Penerima harus peserta aktif atau tim yang ditandai menerima konsumsi.'));
        }

        if (! $this->roster->isEligible($participant, $schedule->meal_type)) {
            throw new InvalidArgumentException(__(':schedule tidak termasuk konsumsi :value.', ['schedule' => $schedule->meal_type->label(), 'value' => ($participant->isParticipant() ? __('peserta tidak asrama') : __('tim pengajar/tim kerja'))]));
        }

        if ($proxy) {
            if (now()->lt($schedule->starts_at) || now()->gt($schedule->date->endOfDay())) {
                throw new InvalidArgumentException(__('Penerimaan diwakilkan hanya bisa dicatat sejak jadwal dibuka sampai akhir hari.'));
            }

            if (blank($note)) {
                throw new InvalidArgumentException(__('Catatan wajib diisi untuk penerimaan diwakilkan (mis. sakit, diantar ke kamar).'));
            }
        } elseif (! $schedule->isOpen()) {
            throw new InvalidArgumentException(__('Di luar waktu pengambilan (:window_label WITA).', ['window_label' => $schedule->windowLabel()]));
        }

        if (MealReceipt::query()->where('meal_schedule_id', $schedule->id)->where('user_id', $participant->id)->exists()) {
            throw new InvalidArgumentException(__('Penerimaan untuk jadwal ini sudah tercatat.'));
        }

        $path = $this->images->storeSignature($signatureDataUri, 'signatures/'.$schedule->date->format('Y/m'));

        try {
            $receipt = MealReceipt::query()->create([
                'meal_schedule_id' => $schedule->id,
                'user_id' => $participant->id,
                'signature_path' => $path,
                'received_at' => now(),
                'latitude' => $latitude,
                'longitude' => $longitude,
                'proxy_by' => $proxy?->id,
                'note' => $note ? trim($note) : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Dua kiriman bersamaan (sinyal lambat/terkirim ulang): yang pertama sudah tersimpan.
            Storage::disk('private')->delete($path);

            throw new InvalidArgumentException(__('Penerimaan untuk jadwal ini sudah tercatat.'));
        }

        event(new MealReceived($receipt));

        return $receipt;
    }
}
