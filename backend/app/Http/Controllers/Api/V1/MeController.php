<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlayerResource;
use App\Models\Season;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $player = $request->user();

        return response()->json([
            'data' => [
                'player' => new PlayerResource($player),
                'cards_count' => DB::table('player_cards')->where('player_id', $player->id)->count(),
                // setVisible passe par la sérialisation du modèle : les dates sortent en AAAA-MM-JJ
                'season' => Season::current()?->setVisible(['name', 'starts_on', 'ends_on']),
            ],
        ]);
    }
}
