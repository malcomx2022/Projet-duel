<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeaderboardRequest;
use App\Services\Leaderboards;
use Illuminate\Http\JsonResponse;

class LeaderboardController extends Controller
{
    /** Sans « kind », la ligue du joueur : le Bénin ou la diaspora, d'après sa ville. */
    public function cities(LeaderboardRequest $request, Leaderboards $leaderboards): JsonResponse
    {
        $player = $request->user();
        $kind = $request->validated('kind') ?? config("duel.cities.{$player->city}.kind", 'home');

        return response()->json($leaderboards->cities($player, $kind));
    }

    public function players(LeaderboardRequest $request, Leaderboards $leaderboards): JsonResponse
    {
        return response()->json($leaderboards->players($request->user(), $request->position()));
    }
}
