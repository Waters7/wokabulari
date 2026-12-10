<?php

namespace App\Http\Controllers;

use App\Exports\QuizImportTemplate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Unduh templat Excel import quiz/pretest/posttest.
 */
class QuizTemplateController extends Controller
{
    public function __invoke(QuizImportTemplate $template): BinaryFileResponse
    {
        return response()->download($template->store(), 'templat-import-quiz.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }
}
