<?php

namespace App\Services;

use App\Models\Player;
use App\Models\Reward;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Lots offerts par les sponsors. Rien ne s'achète et rien ne se tire au sort : un lot va au joueur
 * le mieux classé, d'après une règle fixe et vérifiable (aucun jeu d'argent, règle 2 du projet).
 */
class Rewards
{
    /**
     * Attribue le lot au premier joueur éligible de sa saison :
     *  - joueur actif, au téléphone vérifié, qui n'est pas un compte de l'équipe ;
     *  - dont le numéro n'a encore gagné aucun lot de cette saison (un lot par numéro et par saison) ;
     *  - le mieux classé : au classement figé si la saison est close, au classement en cours sinon.
     *
     * @throws DomainException Le lot est déjà attribué, ou aucun joueur n'est éligible
     */
    public function assignToFirst(Reward $reward): Player
    {
        return DB::transaction(function () use ($reward) {
            // Verrou : deux clics simultanés n'attribuent pas le lot deux fois.
            if (Reward::whereKey($reward->id)->lockForUpdate()->value('status') !== 'to_assign') {
                throw new DomainException(__('admin.rewards.already_assigned'));
            }

            // Numéros déjà gagnants dans cette saison, quel que soit le compte qui les porte.
            $winningPhones = DB::table('rewards')
                ->join('players as winners', 'winners.id', '=', 'rewards.winner_id')
                ->where('rewards.season_id', $reward->season_id)
                ->whereNotNull('winners.phone')
                ->select('winners.phone');

            $eligible = Player::query()
                ->where('players.status', 'active')
                ->where('players.is_staff', false)
                ->whereNotNull('players.phone')
                ->whereNotNull('players.phone_verified_at')
                ->whereNotIn('players.phone', $winningPhones)
                ->select('players.*');

            if ($reward->season?->status === 'closed') {
                // Les niveaux ont été remis à zéro à la clôture : seul le classement figé dit qui était premier.
                $eligible->join('season_standings', fn ($join) => $join
                    ->on('season_standings.player_id', '=', 'players.id')
                    ->where('season_standings.season_id', $reward->season_id))
                    ->orderBy('season_standings.rank');
            } else {
                $eligible->orderByDesc('players.elo')->orderBy('players.id');
            }

            $winner = $eligible->first() ?? throw new DomainException(__('admin.rewards.no_eligible'));

            $reward->update(['winner_id' => $winner->id, 'status' => 'assigned']); // tracé par le trait Auditable

            return $winner;
        });
    }

    /** Attribué → Remis : le gagnant a reçu son lot. */
    public function deliver(Reward $reward): void
    {
        $reward->update(['status' => 'delivered']);
    }
}
