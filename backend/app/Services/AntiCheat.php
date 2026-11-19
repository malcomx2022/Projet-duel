<?php

namespace App\Services;

use App\Models\CheatFlag;
use App\Models\Duel;
use App\Models\DuelAnswer;
use App\Models\Season;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Anti-triche. Le moteur signale un duel suspect à sa clôture (inspect) ; l'équipe décide ensuite :
 * annuler le duel, ce qui rend aux joueurs et aux villes ce qu'il avait changé, ou le classer normal.
 * Une alerte ne bloque rien et ne punit personne toute seule.
 */
class AntiCheat
{
    public function __construct(private Settings $settings, private Leaderboards $leaderboards) {}

    /** À appeler quand un duel vient d'être clos, dans la même transaction. */
    public function inspect(Duel $duel): void
    {
        foreach (array_filter([$this->loop($duel), $this->fastAnswers($duel)]) as [$rule, $detail]) {
            CheatFlag::create(['duel_id' => $duel->id, 'rule' => $rule, 'detail' => $detail]);

            // Le journal note l'alerte, au nom du système : aucun membre de l'équipe n'est à l'origine.
            Audit::record('duel.flagged', $duel, null, ['rule' => $rule] + $detail);
        }
    }

    /**
     * Annule un duel fini : niveaux et points de ville rendus, carte gagnée retirée, alertes closes.
     * Les scores et les réponses restent en base, pour la trace.
     *
     * @throws DomainException Le duel n'est pas (ou plus) fini
     */
    public function cancel(Duel $duel): void
    {
        DB::transaction(function () use ($duel) {
            $duel = Duel::whereKey($duel->id)->lockForUpdate()->firstOrFail();

            if ($duel->state !== 'finished') {
                throw new DomainException(__('admin.duels.not_finished'));
            }

            // Une saison close depuis a déjà remis tous les niveaux à zéro : rendre l'écart fausserait le nouveau départ.
            $levelsReset = Season::where('status', 'closed')->where('closed_at', '>', $duel->finished_at)->exists();
            $restored = [];

            foreach (['a', 'b'] as $side) {
                $playerId = $duel->{"player_{$side}_id"};
                $elo = $levelsReset ? 0 : (int) $duel->{"elo_delta_{$side}"};
                $points = (int) $duel->{"city_points_{$side}"};

                if ($elo !== 0) {
                    DB::table('players')->where('id', $playerId)->decrement('elo', $elo);
                    $restored["elo_{$side}"] = -$elo;
                }

                // ponytail: la ville créditée n'est pas notée sur le duel, on reprend la ville actuelle du joueur.
                // Faux s'il en a changé depuis ; noter la ville sur le duel si le cas se présente.
                if ($points !== 0 && $duel->season_id !== null) {
                    $debited = DB::table('city_scores')
                        ->where('season_id', $duel->season_id)
                        ->where('city', DB::table('players')->where('id', $playerId)->value('city'))
                        ->update(['points' => DB::raw("greatest(points - {$points}, 0)"), 'updated_at' => now()]);

                    // Le journal ne dit « rendu » que si une ville a bien été débitée.
                    if ($debited > 0) {
                        $restored["city_points_{$side}"] = -$points;
                    }
                }
            }

            $restored['cards'] = -DB::table('player_cards')->where('duel_id', $duel->id)->delete();

            $duel->state = 'cancelled';
            $duel->save();
            CheatFlag::where('duel_id', $duel->id)->where('decision', 'pending')->update(['decision' => 'cancelled']);

            Audit::record('duel.cancelled', $duel, ['state' => 'finished'], ['state' => 'cancelled'] + array_filter($restored));
        });

        $this->leaderboards->forgetCities($duel->season_id);
        $this->leaderboards->rebuild();
        $duel->refresh();
    }

    /** Classe le duel normal : ses alertes sont closes, rien d'autre ne change. */
    public function clear(Duel $duel): void
    {
        $cleared = CheatFlag::where('duel_id', $duel->id)->where('decision', 'pending')->update(['decision' => 'cleared']);

        if ($cleared > 0) {
            Audit::record('duel.cleared', $duel, null, ['flags' => $cleared]);
        }
    }

    /**
     * Comptes en boucle : les deux mêmes comptes enchaînent les duels classés. Un défi par lien ne compte pas,
     * il ne rapporte rien.
     *
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    private function loop(Duel $duel): ?array
    {
        if ($duel->player_b_id === null || $duel->mode === 'challenge') {
            return null;
        }

        $pair = [$duel->player_a_id, $duel->player_b_id];
        $count = Duel::query()
            ->where('state', 'finished')
            ->where('mode', '!=', 'challenge')
            ->where('finished_at', '>=', now()->subHour())
            ->whereIn('player_a_id', $pair)
            ->whereIn('player_b_id', $pair)
            ->count();

        return $count >= $this->settings->int('anticheat.pair_per_hour') ? ['loop', ['count' => $count]] : null;
    }

    /**
     * Réponses trop rapides : un joueur présent répond plusieurs fois sous duel.min_ms, le temps qu'il faut
     * au moins pour lire. Un temps écoulé n'est pas une réponse.
     *
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    private function fastAnswers(Duel $duel): ?array
    {
        $limit = $this->settings->int('duel.min_ms');

        $worst = DuelAnswer::query()
            ->where('duel_id', $duel->id)
            ->whereIn('player_id', $duel->livePlayerIds())
            ->whereNotNull('answer_index')
            ->where('elapsed_ms', '<', $limit)
            ->selectRaw('player_id, count(*) as fast')
            ->groupBy('player_id')
            ->orderByDesc('fast')
            ->first();

        return $worst !== null && $worst->fast >= $this->settings->int('anticheat.fast_answers')
            ? ['fast_answers', ['player_id' => $worst->player_id, 'count' => (int) $worst->fast, 'ms' => $limit]]
            : null;
    }
}
