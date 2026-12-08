<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateMeRequest;
use App\Http\Resources\PlayerResource;
use App\Models\Player;
use App\Models\Season;
use App\Services\Notifications;
use App\Services\Players;
use App\Services\Settings;
use App\Services\SponsorExposure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->respond($request->user());
    }

    /**
     * Le joueur change de ville ou de langue. Le pays suit la ville. Les points déjà donnés restent
     * à l'ancienne ville ; les suivants iront à la nouvelle. Il donne ou retire aussi son accord aux notifications.
     */
    public function update(UpdateMeRequest $request, Notifications $notifications): JsonResponse
    {
        $player = $request->user();
        $data = $request->safe()->except('notifications_opt_in');

        if (isset($data['city'])) {
            $data['country'] = config('duel.cities')[$data['city']]['country'];
        }

        $player->update($data);

        if ($request->has('notifications_opt_in')) {
            $notifications->setOptIn($player, $request->boolean('notifications_opt_in'));
        }

        return $this->respond($player);
    }

    /** Le joueur supprime son compte : il est déconnecté de tous ses appareils et ne peut pas le retrouver. */
    public function destroy(Request $request, Players $players): Response
    {
        $players->deleteAccount($request->user());

        return response()->noContent();
    }

    private function respond(Player $player): JsonResponse
    {
        return response()->json([
            'data' => [
                'player' => new PlayerResource($player),
                'cards_count' => DB::table('player_cards')->where('player_id', $player->id)->count(),
                // setVisible passe par la sérialisation du modèle : les dates sortent en AAAA-MM-JJ.
                // Le sponsor principal de la saison s'y ajoute (lot 8) : son logo servi ici compte pour un affichage.
                'season' => ($season = Season::current())
                    ? $season->setVisible(['name', 'starts_on', 'ends_on'])->toArray() + ['sponsor' => app(SponsorExposure::class)->serve($player, 'home')]
                    : null,
                // Seules les fonctionnalités actives : une fonctionnalité coupée dans les réglages disparaît du jeu.
                'features' => array_keys(array_filter((array) app(Settings::class)->get('features', []))),
                // L'accord du joueur aux campagnes par SMS (lot 8) : sans lui, aucun SMS ne part. Et la clé publique
                // avec laquelle le navigateur s'abonne aux notifications, nulle tant que le serveur n'a pas ses clés.
                'notifications' => ['opt_in' => $player->notifications_opt_in_at !== null, 'push_key' => app(Notifications::class)->pushKey()],
            ],
        ]);
    }
}
