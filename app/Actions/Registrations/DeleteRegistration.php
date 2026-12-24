<?php

namespace App\Actions\Registrations;

use App\Models\Registration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Hapus pendaftaran beserta berkasnya secara permanen (mis. permintaan penghapusan data).
 */
class DeleteRegistration
{
    public function handle(Registration $registration): void
    {
        if ($registration->isEnrolled()) {
            throw new InvalidArgumentException(__('Pendaftar ini sudah menjadi peserta. Kelola datanya di menu Peserta.'));
        }

        $paths = $registration->documents()->pluck('path')->all();
        DB::transaction(function () use ($registration) {
            $registration->documents()->delete();
            $registration->delete();
        });
        Storage::disk('private')->delete($paths);
    }
}
