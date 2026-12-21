<?php

namespace App\Http\Controllers;

use App\Exports\ReportExport;
use App\Models\ProgramEvaluation;
use App\Services\Evaluations\EvaluationReport;
use App\Support\Letterhead;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unduh hasil survei (Excel atau PDF berkop). Isinya sama dengan halaman hasil: rekap per aspek,
 * per pertanyaan, dan jawaban terbuka, tanpa identitas responden pada survei anonim.
 */
class EvaluationResultsExportController extends Controller
{
    public function excel(Request $request, ProgramEvaluation $evaluation, EvaluationReport $builder): BinaryFileResponse
    {
        $this->authorize('export', $evaluation);
        $report = $builder->build($evaluation);
        $this->log($request, $evaluation, 'Excel');

        return Excel::download(new ReportExport($report, $builder->scope($evaluation)), $this->fileName($evaluation).'.xlsx');
    }

    public function pdf(Request $request, ProgramEvaluation $evaluation, EvaluationReport $builder): Response
    {
        $this->authorize('export', $evaluation);
        $report = $builder->build($evaluation);
        $this->log($request, $evaluation, 'PDF');

        $pdf = Pdf::loadView('pdf.report', [
            'report' => $report,
            'scope' => $builder->scope($evaluation),
            'kop' => Letterhead::pdf(),
            'printedAt' => now(),
            'printedBy' => $request->user()?->name,
        ])->setPaper('a4', 'landscape');

        return response(Letterhead::output($pdf), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->fileName($evaluation).'.pdf"',
        ]);
    }

    protected function fileName(ProgramEvaluation $evaluation): string
    {
        return 'hasil-survei-'.Str::limit(Str::slug($evaluation->title), 80, '').'-'.now()->format('Y-m-d');
    }

    protected function log(Request $request, ProgramEvaluation $evaluation, string $format): void
    {
        activity('survei')->causedBy($request->user())->performedOn($evaluation)->withProperties(['format' => $format])->log('Mengunduh hasil survei');
    }
}
