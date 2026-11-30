<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDuelRequest;
use App\Http\Resources\DuelResource;
use App\Models\Duel;
use App\Services\DailyChallenges;
use App\Services\DuelEngine;
use App\Services\Matchmaker;
use App\Services\Tournaments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Lancer un duel, puis le suivre jusqu'à son résultat. La logique est dans Matchmaker et DuelEngine. */
class DuelController extends Controller
{
    public function store(StoreDuelRequest $request, Matchmaker $matchmaker, DailyChallenges $daily, Tournaments $tournaments): JsonResponse
    {
        $duel = match (true) {
            $request->validated('mode') === 'daily' => $daily->start($request->user()),
            $request->has('tournament') => $tournaments->start($request->user(), $request->integer('tournament')),
            default => $matchmaker->start($request->user(), $request->validated('challenge')),
        };

        return $this->respond($request, $duel, 201);
    }

    /**
     * La PWA rappelle ce point d'accès pendant la recherche et après sa dernière réponse. C'est ici que
     * la recherche bascule en différé et que les abandons se constatent : rien ne tourne en tâche de fond.
     */
    public function show(Request $request, Duel $duel, Matchmaker $matchmaker, DuelEngine $engine): JsonResponse
    {
        Gate::forUser($request->user())->authorize('play', $duel);

        return $this->respond($request, $engine->refresh($matchmaker->resolve($duel)));
    }

    private function respond(Request $request, Duel $duel, int $status = 200): JsonResponse
    {
        return response()->json(['data' => ['duel' => (new DuelResource($duel))->resolve($request)]], $status);
    }
}
