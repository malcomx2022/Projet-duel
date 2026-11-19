<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DailyChallenges;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** État du défi du jour pour le joueur. Le défi se lance par POST /duels avec mode « daily ». */
class DailyChallengeController extends Controller
{
    public function __invoke(Request $request, DailyChallenges $daily): JsonResponse
    {
        return response()->json(['data' => $daily->summary($request->user())]);
    }
}
