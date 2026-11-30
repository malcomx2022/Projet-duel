<?php

namespace App\Http\Resources;

use App\Models\Duel;
use App\Models\Player;
use App\Services\Cards;
use App\Services\DuelEngine;
use App\Services\Settings;
use App\Services\Trails;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un duel vu par le joueur connecté : de quoi afficher la recherche, le duel en cours et l'écran de résultat
 * sans autre appel. Ne contient jamais de bonne réponse.
 *
 * @mixin Duel
 */
class DuelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Duel $duel */
        $duel = $this->resource;
        $me = $request->user();
        $side = $duel->sideOf($me->id);
        $other = $side === 'a' ? 'b' : 'a';
        $opponent = $side === 'a' ? $duel->playerB : $duel->playerA;
        $finished = $duel->state === 'finished';

        $answers = $duel->answers()->where('player_id', $me->id)->whereNotNull('answered_at')->orderBy('position')->pluck('is_correct');

        return [
            'id' => $duel->id,
            'mode' => $duel->mode,
            'state' => $duel->state,
            // Côté du joueur connecté : il ignore les événements du temps réel qui portent ce côté.
            'side' => $side,
            // Nul tant que le duel n'est pas clos, et pour une partie jouée sans adversaire.
            'outcome' => match (true) {
                ! $finished || $opponent === null => null,
                $duel->winner_id === $me->id => 'win',
                $duel->winner_id === null => 'draw',
                default => 'lose',
            },
            'questions_count' => $duel->questions()->count() ?: app(Settings::class)->int('duel.questions'),
            'seconds' => app(Settings::class)->int('duel.seconds'),
            'channel' => "duel.{$duel->id}",
            'me' => [
                // (int) : un duel tout juste créé n'a pas encore relu le zéro posé par la base.
                'score' => (int) $duel->{"score_{$side}"},
                'elo' => Player::whereKey($me->id)->value('elo'),
                'elo_delta' => $duel->{"elo_delta_{$side}"},
                'city' => $me->city,
                'city_points' => $duel->{"city_points_{$side}"},
                'answers' => $answers->all(),
            ],
            'opponent' => $opponent === null ? null : [
                'nickname' => $opponent->nickname,
                'city' => $opponent->city,
                'score' => $finished
                    ? (int) $duel->{"score_{$other}"}
                    : (int) app(DuelEngine::class)->opponentScore($duel, $side, $answers->count()),
            ],
            'card' => $finished ? app(Cards::class)->wonIn($duel, $me) : null,
            'challenge_url' => $finished && ! in_array($duel->mode, ['daily', 'tournament'], true)
                ? rtrim(config('duel.frontend_url'), '/')."/#/defi/{$duel->id}-{$side}"
                : null,
            // Offre de parcours après une victoire : décidée ici, jamais dans le navigateur (lot 6).
            'trail_offer' => $finished ? app(Trails::class)->offerAfter($duel, $me) : null,
        ];
    }
}
