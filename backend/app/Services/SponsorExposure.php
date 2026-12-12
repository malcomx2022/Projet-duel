<?php

namespace App\Services;

use App\Models\Player;
use App\Models\Season;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Emplacement du sponsor dans le jeu (lot 8) : le sponsor principal de la saison en cours, montré sur l'accueil
 * et sur le classement des villes. Quand le serveur sert son logo à un joueur, il le note une fois par jour
 * et par emplacement : c'est la seule mesure d'audience du bilan sponsor. « Servi », pas « vu ».
 */
class SponsorExposure
{
    public const PLACEMENTS = ['home', 'leaderboard'];

    /**
     * Le sponsor à montrer à ce joueur à cet emplacement, ou rien. Note l'affichage si un logo est servi.
     *
     * @return array{name: string, logo_url: ?string}|null
     */
    public function serve(Player $player, string $placement): ?array
    {
        // La saison active seulement, comme le classement des villes : Season::current() rend aussi une saison
        // programmée, dont le logo serait servi et compté avant son début.
        $sponsor = Season::active()?->sponsor;

        // Revue fonctionnelle du 12 décembre : un prospect n'a pas d'emplacement, et n'aurait jamais de bilan.
        if ($sponsor === null || ! in_array($sponsor->status, SponsorReports::STATUSES, true)) {
            return null;
        }

        if ($sponsor->logo_path === null) {
            return ['name' => $sponsor->name, 'logo_url' => null]; // rien n'est servi : rien n'est compté
        }

        // Les comptes de l'équipe voient l'emplacement, mais ne comptent pas dans l'audience.
        if (! $player->is_staff) {
            $day = now(config('duel.timezone'))->toDateString();

            // Une clé de cache par joueur, jour et emplacement : après le premier affichage du jour, plus aucune écriture.
            if (Cache::add($key = "exposure:{$sponsor->id}:{$player->id}:{$placement}:{$day}", true, now()->addDay())) {
                try {
                    // L'index unique fait foi si le cache a été vidé entre-temps.
                    DB::table('sponsor_exposures')->insertOrIgnore([
                        'sponsor_id' => $sponsor->id, 'player_id' => $player->id, 'placement' => $placement, 'seen_on' => $day, 'created_at' => now(),
                    ]);
                } catch (Throwable $e) {
                    // L'affichage n'est pas noté : la clé est rendue pour qu'il le soit au prochain passage, l'erreur
                    // va au journal, et le joueur garde son accueil (GET /me ne tombe pas pour une mesure d'audience).
                    Cache::forget($key);
                    report($e);
                }
            }
        }

        return ['name' => $sponsor->name, 'logo_url' => Storage::disk('public')->url($sponsor->logo_path)];
    }
}
