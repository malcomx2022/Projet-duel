<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Tournament;
use App\Services\Tournaments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tournois côté joueur. La partie elle-même se lance par POST /duels avec « tournament ». */
class TournamentController extends Controller
{
    /** GET /tournaments : tournois à venir ou en cours, et le dernier terminé avec son classement. */
    public function index(Request $request, Tournaments $tournaments): JsonResponse
    {
        return response()->json(['data' => $tournaments->catalogue($request->user())]);
    }

    /** POST /tournaments/{tournament}/entries : inscription gratuite. 201, ou 200 si le joueur est déjà inscrit. */
    public function register(Request $request, Tournament $tournament, Tournaments $tournaments): JsonResponse
    {
        // Le tournoi d'une autre édition n'existe pas pour ce jeu.
        abort_unless($tournament->country === config('duel.country'), 404);

        [$entry, $created] = $tournaments->register($request->user(), $tournament);

        return response()->json(['data' => [
            'tournament_id' => $tournament->id,
            'registered' => true,
            'registered_at' => $entry->created_at->utc()->toIso8601ZuluString(),
        ]], $created ? 201 : 200);
    }
}
