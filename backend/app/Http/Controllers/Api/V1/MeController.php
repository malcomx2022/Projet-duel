<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateMeRequest;
use App\Http\Resources\PlayerResource;
use App\Models\Player;
use App\Models\Season;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->respond($request->user());
    }

    /**
     * Le joueur change de ville ou de langue. Le pays suit la ville. Les points déjà donnés restent
     * à l'ancienne ville ; les suivants iront à la nouvelle.
     */
    public function update(UpdateMeRequest $request): JsonResponse
    {
        $player = $request->user();
        $data = $request->validated();

        if (isset($data['city'])) {
            $data['country'] = config('duel.cities')[$data['city']]['country'];
        }

        $player->update($data);

        return $this->respond($player);
    }

    private function respond(Player $player): JsonResponse
    {
        return response()->json([
            'data' => [
                'player' => new PlayerResource($player),
                'cards_count' => DB::table('player_cards')->where('player_id', $player->id)->count(),
                // setVisible passe par la sérialisation du modèle : les dates sortent en AAAA-MM-JJ
                'season' => Season::current()?->setVisible(['name', 'starts_on', 'ends_on']),
                // Seules les fonctionnalités actives : une fonctionnalité coupée dans les réglages disparaît du jeu.
                'features' => array_keys(array_filter((array) app(Settings::class)->get('features', []))),
            ],
        ]);
    }
}
