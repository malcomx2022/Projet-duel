<?php

namespace App\Services;

use App\Models\Player;
use App\Models\Reward;
use App\Models\Season;
use App\Models\Tournament;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Lots offerts par les sponsors. Rien ne s'achète et rien ne se tire au sort : un lot va au joueur
 * le mieux classé, d'après une règle fixe et vérifiable (aucun jeu d'argent, règle 2 du projet).
 */
class Rewards
{
    /**
     * Attribue le lot au premier joueur éligible du classement figé de sa saison :
     *  - la saison est close : tant qu'elle court, le premier peut changer, et entre deux saisons tous
     *    les niveaux valent 1200, si bien que « le premier » ne voudrait rien dire ;
     *  - joueur actif, au téléphone vérifié, qui n'est pas un compte de l'équipe ;
     *  - dont le numéro n'a encore gagné aucun lot de cette saison (un lot par numéro et par saison).
     * À égalité de niveau, le classement figé a déjà départagé : le compte le plus ancien passe devant.
     *
     * @throws DomainException La saison n'est pas close, le lot est déjà attribué, ou aucun joueur n'est éligible
     */
    public function assignToFirst(Reward $reward): Player
    {
        return DB::transaction(function () use ($reward) {
            // Verrou sur la saison : deux lots de la même saison s'attribuent l'un après l'autre,
            // sinon ils pourraient aller au même numéro.
            $season = Season::whereKey($reward->season_id)->lockForUpdate()->first();

            // Le lot d'un tournoi (lot 8) suit le classement figé du tournoi ; les autres, celui de la saison.
            $tournament = $reward->tournament_id ? Tournament::find($reward->tournament_id) : null;

            if ($reward->tournament_id ? $tournament?->status !== 'finished' : $season?->status !== 'closed') {
                throw new DomainException(__($reward->tournament_id ? 'admin.rewards.tournament_open' : 'admin.rewards.season_open'));
            }

            $this->expect($reward, 'to_assign', 'already_assigned');

            // Numéros déjà gagnants dans cette saison, quel que soit le compte qui les porte.
            $winningPhones = DB::table('rewards')
                ->join('players as winners', 'winners.id', '=', 'rewards.winner_id')
                ->where('rewards.season_id', $season->id)
                ->whereNotNull('winners.phone')
                ->select('winners.phone');

            $winner = Player::query()
                ->when($tournament, fn ($query) => $query
                    ->join('tournament_entries as standings', fn ($join) => $join
                        ->on('standings.player_id', '=', 'players.id')
                        ->where('standings.tournament_id', $tournament->id))
                    ->whereNotNull('standings.rank')
                    ->select(['players.*', 'standings.rank as standing_rank', 'standings.score as standing_elo']),
                    fn ($query) => $query
                        ->join('season_standings as standings', fn ($join) => $join
                            ->on('standings.player_id', '=', 'players.id')
                            ->where('standings.season_id', $season->id))
                        ->select(['players.*', 'standings.rank as standing_rank', 'standings.elo as standing_elo']))
                ->where('players.status', 'active')
                ->where('players.is_staff', false)
                ->whereNotNull('players.phone')
                ->whereNotNull('players.phone_verified_at')
                ->whereNotIn('players.phone', $winningPhones)
                ->orderBy('standings.rank')
                ->first()
                ?? throw new DomainException(__('admin.rewards.no_eligible'));

            $reward->forceFill(['winner_id' => $winner->id, 'status' => 'assigned'])->saveQuietly();

            // Une ligne qui dit pourquoi ce joueur : son rang et son niveau au classement figé.
            Audit::record('reward.assigned', $reward, ['status' => 'to_assign'], [
                'label' => $reward->label, 'status' => 'assigned', 'winner_id' => $winner->id, 'nickname' => $winner->nickname,
                'rank' => (int) $winner->standing_rank, ($tournament ? 'score' : 'elo') => (int) $winner->standing_elo,
            ]);

            app(Webhooks::class)->dispatch('reward.assigned', ['id' => $reward->id, 'name' => $reward->label, 'sponsor' => $reward->sponsor?->name]);

            return $winner;
        });
    }

    /**
     * Attribué → À attribuer : le lot est repris à son gagnant (erreur, joueur convaincu de triche après coup).
     * Un lot déjà remis ne se reprend pas ici.
     *
     * @throws DomainException Le lot n'est pas au statut Attribué
     */
    public function unassign(Reward $reward): void
    {
        DB::transaction(function () use ($reward) {
            $this->expect($reward, 'assigned', 'not_assigned');

            $winnerId = $reward->winner_id;
            $reward->forceFill(['winner_id' => null, 'status' => 'to_assign'])->saveQuietly();

            Audit::record('reward.unassigned', $reward, ['status' => 'assigned', 'winner_id' => $winnerId], [
                'label' => $reward->label, 'status' => 'to_assign', 'winner_id' => null,
            ]);
        });
    }

    /**
     * Attribué → Remis : le gagnant a reçu son lot. Un gagnant qui a supprimé son compte ne peut plus le recevoir
     * (son numéro est effacé) : le lot se reprend et repart au suivant.
     *
     * @throws DomainException Le lot n'est pas au statut Attribué, ou son gagnant a supprimé son compte
     */
    public function deliver(Reward $reward): void
    {
        DB::transaction(function () use ($reward) {
            $this->expect($reward, 'assigned', 'not_assigned');
            if ($reward->winner()->first()?->trashed()) {
                throw new DomainException(__('admin.rewards.winner_deleted'));
            }
            $reward->update(['status' => 'delivered']); // tracé par le trait Auditable
        });
    }

    /** Relit le statut sous verrou : le bouton a pu être affiché avant qu'un autre membre n'agisse. */
    private function expect(Reward $reward, string $status, string $refusal): void
    {
        if (Reward::whereKey($reward->id)->lockForUpdate()->value('status') !== $status) {
            throw new DomainException(__("admin.rewards.{$refusal}"));
        }
    }
}
