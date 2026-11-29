<?php

namespace App\Services;

use App\Jobs\SendAnalyticsEvent;
use App\Models\Duel;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Mesure de l'audience (PostHog). Les événements partent du serveur, jamais du navigateur, par la file
 * d'attente, avec l'identifiant du joueur pour seul lien : ni pseudo, ni numéro, ni adresse IP.
 * La mesure est un confort : rien de ce qui s'y passe ne doit gêner un joueur. Elle se coupe dans les
 * réglages (analytics.enabled), et ne fait rien tant que la clé du projet n'est pas dans l'environnement.
 */
class Analytics
{
    /**
     * Les cinq événements du lot 4 et les quatre des parcours (lot 6), et les seules propriétés que chacun peut
     * porter. Toute autre est écartée : c'est cette liste qui garantit qu'aucune donnée personnelle ne part.
     * La question à laquelle chaque événement répond est dans docs/plans/lot-4.md (groupe D) et lot-6.md (constat 9).
     */
    public const EVENTS = [
        'player_registered' => ['country', 'city', 'locale'],
        'duel_finished' => ['mode', 'outcome', 'score'],
        'daily_challenge_finished' => ['score', 'streak_days'],
        'challenge_accepted' => [],
        'phone_verified' => ['recovered'],
        'trail_offer_seen' => ['trail_id', 'type'],
        'trail_offer_opened' => ['trail_id', 'type'],
        'trail_purchased' => ['trail_id', 'type', 'gift'],
        'trail_completed' => ['trail_id', 'type', 'gift'],
    ];

    public function __construct(private Settings $settings, private Dispatcher $queue) {}

    public function enabled(): bool
    {
        return filled(config('services.posthog.key')) && $this->settings->get('analytics.enabled', false) === true;
    }

    /** @param array<string, mixed> $properties */
    public function track(string $event, string $playerId, array $properties = []): void
    {
        // Tout est sous rescue : une erreur ici (file d'attente arrêtée, événement mal nommé) est notée, pas subie.
        rescue(function () use ($event, $playerId, $properties) {
            if (! array_key_exists($event, self::EVENTS)) {
                throw new LogicException("Événement de mesure inconnu : {$event}");
            }

            if (! $this->enabled()) {
                return;
            }

            $job = new SendAnalyticsEvent($event, $playerId, Arr::only($properties, self::EVENTS[$event]), now()->toIso8601String());

            // Après la transaction : un duel annulé par une erreur ne laisse pas d'événement derrière lui.
            DB::afterCommit(fn () => rescue(fn () => $this->queue->dispatch($job)));
        });
    }

    /** Un duel vient de se clore : un événement par joueur présent. Le défi du jour a le sien. */
    public function duelFinished(Duel $duel): void
    {
        rescue(function () use ($duel) {
            if ($duel->mode === 'daily') {
                $this->track('daily_challenge_finished', $duel->player_a_id, [
                    'score' => $duel->score_a, 'streak_days' => $duel->playerA->streak_days,
                ]);

                return;
            }

            // En différé et en défi, le joueur B est l'auteur d'une partie enregistrée : il n'était pas là.
            foreach ($duel->mode === 'live' ? ['a', 'b'] : ['a'] as $side) {
                $playerId = $duel->{"player_{$side}_id"};

                $this->track('duel_finished', $playerId, [
                    'mode' => $duel->mode,
                    'outcome' => match (true) {
                        $duel->player_b_id === null => 'solo',
                        $duel->winner_id === null => 'draw',
                        default => $duel->winner_id === $playerId ? 'win' : 'lose',
                    },
                    'score' => $duel->{"score_{$side}"},
                ]);
            }
        });
    }
}
