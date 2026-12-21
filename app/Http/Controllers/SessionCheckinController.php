<?php

namespace App\Http\Controllers;

use App\Exports\SessionCheckinsExport;
use App\Models\LearningSession;
use App\Models\SessionCheckin;
use App\Services\QrCodeService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Poster QR dan unduhan daftar hadir absen QR tanpa login.
 */
class SessionCheckinController extends Controller
{
    public function poster(LearningSession $session, QrCodeService $qr): View
    {
        $this->authorize('viewAny', [SessionCheckin::class, $session]);
        abort_unless(filled($session->public_checkin_token), 404);

        $url = route('checkin.public', $session->public_checkin_token);

        return view('print.checkin-poster', ['session' => $session, 'url' => $url, 'qr' => $qr->svg($url, 520)]);
    }

    public function excel(LearningSession $session): BinaryFileResponse
    {
        $this->authorize('viewAny', [SessionCheckin::class, $session]);

        return Excel::download(new SessionCheckinsExport($session), 'daftar-hadir-'.Str::slug($session->topic).'-'.$session->date->format('Y-m-d').'.xlsx');
    }
}
