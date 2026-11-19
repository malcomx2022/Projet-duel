<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreQuestionReportRequest;
use App\Services\QuestionReports;
use Illuminate\Http\JsonResponse;

class QuestionReportController extends Controller
{
    public function __invoke(StoreQuestionReportRequest $request, QuestionReports $reports): JsonResponse
    {
        $reports->report($request->user(), $request->integer('question_id'), $request->validated('reason'));

        return response()->json(['data' => ['question_id' => $request->integer('question_id'), 'status' => 'open']], 201);
    }
}
