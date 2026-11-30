<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeaderboardRequest;
use App\Services\Leaderboards;
use App\Services\SponsorExposure;
use Illuminate\Http\JsonResponse;

class LeaderboardController extends Controller
{
    /** Sans « kind », la ligue du joueur : le Bénin ou la diaspora, d'après sa ville. */
    public function cities(LeaderboardRequest $request, Leaderboards $leaderboards): JsonResponse
    {
        $player = $request->user();
        $kind = $request->validated('kind') ?? config("duel.cities.{$player->city}.kind", 'home');

        // Le sponsor de la saison figure aussi sur le classement des villes (lot 8) ; l'affichage est compté.
        $payload = $leaderboards->cities($player, $kind);
        $payload['meta']['sponsor'] = app(SponsorExposure::class)->serve($player, 'leaderboard');

        return response()->json($payload);
    }

    public function players(LeaderboardRequest $request, Leaderboards $leaderboards): JsonResponse
    {
        return response()->json($leaderboards->players($request->user(), $request->position()));
    }
}
