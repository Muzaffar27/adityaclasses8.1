<?php

namespace App\Http\Controllers;

use App\Services\{GenerationReport, QuestionAnswerKeyService, TestPaperReadinessService};
use Illuminate\Http\Request;

class GenerationReportController extends Controller
{
    public function __invoke(Request $request, GenerationReport $report, TestPaperReadinessService $bank, QuestionAnswerKeyService $keys)
    {
        $keys->authorize($request->user());
        return response()->json($report->snapshot($bank, $keys))->header('Cache-Control', 'private, no-store');
    }
}
