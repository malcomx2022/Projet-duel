<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePlayerRequest;
use App\Http\Resources\PlayerResource;
use App\Models\Player;
use App\Services\Analytics;
use Illuminate\Http\JsonResponse;

class PlayerController extends Controller
{
    public function store(StorePlayerRequest $request, Analytics $analytics): JsonResponse
    {
        $data = $request->validated();

        $player = Player::create([
            ...$data,
            'country' => config('duel.cities')[$data['city']]['country'],
            'locale' => $data['locale'] ?? config('app.locale'),
        ])->refresh(); // relit les valeurs par défaut posées par la base (niveau, série)

        $analytics->track('player_registered', $player->id, $player->only(['country', 'city', 'locale']));

        return response()->json([
            'data' => [
                'player' => new PlayerResource($player),
                'token' => $player->createToken('game')->plainTextToken,
            ],
        ], 201);
    }
}
