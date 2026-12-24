<?php

namespace App\Http\Controllers;

use App\Exports\RegistrationsExport;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\RegistrationPeriod;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unduhan data pendaftar kelas magang untuk panitia.
 */
class RegistrationController extends Controller
{
    public function excel(RegistrationPeriod $period): BinaryFileResponse
    {
        $this->authorize('viewAny', Registration::class);

        return Excel::download(new RegistrationsExport($period), 'pendaftar-'.Str::slug($period->name).'.xlsx');
    }

    /** Berkas pendaftar dari disk private. */
    public function document(RegistrationDocument $document): StreamedResponse
    {
        $this->authorize('view', $document->registration);
        abort_unless(Storage::disk('private')->exists($document->path), 404);

        $name = Str::slug($document->registration->name.' '.$document->label).'.'.pathinfo($document->path, PATHINFO_EXTENSION);

        return Storage::disk('private')->response($document->path, $name, ['Content-Type' => $document->mime, 'Cache-Control' => 'private, no-store']);
    }
}
