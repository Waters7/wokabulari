<?php

namespace App\Actions\Participants;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

/**
 * Atur kata sandi satu atau banyak peserta oleh pengelola peserta:
 * kembalikan ke sandi awal program, atau isi kata sandi baru pilihan pengelola.
 */
class SetParticipantPassword
{
    /**
     * @param  iterable<int>  $userIds
     * @param  string|null  $password  null = sandi awal program (selalu wajib diganti saat login berikutnya)
     * @return int jumlah peserta yang diubah
     */
    public function handle(iterable $userIds, ?string $password, bool $mustChange, User $actor): int
    {
        $useDefault = blank($password);

        if ($useDefault) {
            $password = config('wokabulari.participant_default_password');

            if (blank($password)) {
                throw new InvalidArgumentException(__('Kata sandi awal peserta belum diatur (PARTICIPANT_DEFAULT_PASSWORD).'));
            }

            // Sandi awal diketahui semua peserta, jadi wajib diganti.
            $mustChange = true;
        }

        // Hanya akun peserta; akun pengajar/tim kerja tidak bisa diubah dari sini.
        $participants = User::query()->participants()->whereIn('id', collect($userIds)->all())->orderBy('name')->get();
        // Hash sekali untuk semua peserta.
        $hash = Hash::make($password);

        DB::transaction(function () use ($participants, $hash, $mustChange) {
            foreach ($participants as $participant) {
                $participant->forceFill(['password' => $hash, 'must_change_password' => $mustChange])->saveQuietly();
            }
        });

        if ($participants->isNotEmpty()) {
            $log = activity('pengguna')->causedBy($actor)->withProperties([
                'jumlah' => $participants->count(),
                'peserta' => $participants->pluck('name')->all(),
                'wajib_ganti' => $mustChange,
            ]);

            if ($participants->count() === 1) {
                $log->performedOn($participants->first());
            }

            $log->log($useDefault ? __('Mengatur ulang kata sandi peserta ke sandi awal') : __('Mengatur kata sandi baru untuk peserta'));
        }

        return $participants->count();
    }
}
