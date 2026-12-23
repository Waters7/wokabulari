<?php

namespace App\Http\Controllers;

use App\Services\LandingOverview;
use App\Support\Locale;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Halaman depan untuk umum. Pengguna yang sudah masuk langsung ke beranda.
 * Bahasa dipilih lewat ?lang= supaya tautan bisa dibagikan dalam bahasa tertentu.
 */
class LandingController extends Controller
{
    public function __invoke(Request $request, LandingOverview $overview): View|RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route('dashboard');
        }

        $chosen = $request->query('lang');
        if (is_string($chosen) && Locale::isLanding($chosen)) {
            $request->session()->put('locale', $chosen);
        }
        Locale::applyLanding($request->session()->get('locale'));

        $current = $overview->classrooms();

        return view('landing', [
            'classrooms' => $current->isNotEmpty() ? $current : $overview->lastFinished(),
            'hasCurrent' => $current->isNotEmpty(),
        ]);
    }
}
