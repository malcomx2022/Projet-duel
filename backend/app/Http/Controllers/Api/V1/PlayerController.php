<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePlayerRequest;
use App\Http\Resources\PlayerResource;
use App\Models\Player;
use Illuminate\Http\JsonResponse;

class PlayerController extends Controller
{
    public function store(StorePlayerRequest $request): JsonResponse
    {
        $data = $request->validated();

        $player = Player::create([
            ...$data,
            'country' => config('duel.cities')[$data['city']]['country'],
            'locale' => $data['locale'] ?? config('app.locale'),
        ])->refresh(); // relit les valeurs par défaut posées par la base (niveau, série)

        return response()->json([
            'data' => [
                'player' => new PlayerResource($player),
                'token' => $player->createToken('game')->plainTextToken,
            ],
        ], 201);
    }
}
