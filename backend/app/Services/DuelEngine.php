<?php

namespace App\Services;

use App\Events\DuelFinished;
use App\Events\OpponentProgressed;
use App\Models\Duel;
use App\Models\DuelAnswer;
use App\Models\Player;
use App\Models\Question;
use App\Models\QuestionTranslation;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Moteur du duel. Le serveur fait foi : il envoie les questions une à une sans leur réponse, horodate l'envoi
 * et la réception, calcule les points, clôt le duel et met à jour niveaux et villes.
 *
 * Chaque joueur avance à son rythme sur les mêmes questions : le moteur est le même en direct, en différé
 * et pour le défi du jour. Toute entrée verrouille la ligne du duel, donc deux requêtes sur le même duel
 * passent l'une après l'autre.
 *
 * Rien ne tourne en tâche de fond : les échéances dépassées et les abandons se constatent à la requête
 * suivante sur le duel (voir settle).
 */
class DuelEngine
{
    public function __construct(
        private Settings $settings,
        private QuestionDraw $draw,
        private Cards $cards,
        private Leaderboards $leaderboards,
    ) {}

    /**
     * Question courante du joueur. Rappeler la méthode renvoie la même question : le temps continue de courir.
     *
     * @return array<string, mixed>
     *
     * @throws ConflictHttpException Le duel n'est pas en cours, ou le joueur a fini ses questions
     */
    public function question(Duel $duel, Player $player): array
    {
        $payload = DB::transaction(function () use ($duel, $player) {
            $duel = $this->lock($duel);
            $this->settle($duel);

            if ($duel->state !== 'playing') {
                return null;
            }

            $row = $duel->answers()->where('player_id', $player->id)->orderByDesc('position')->first();

            if ($row === null || $row->answered_at !== null) {
                $position = ($row->position ?? 0) + 1;

                if ($position > $duel->questions()->count()) {
                    return null;
                }

                $row = $duel->answers()->create(['player_id' => $player->id, 'position' => $position, 'served_at' => now()]);
            }

            $question = $this->questionAt($duel, $row->position);
            $limit = $this->limitMs();

            return [
                'position' => $row->position,
                'total' => $duel->questions()->count(),
                'decisive' => (bool) $question->pivot->decisive,
                'question_id' => $question->id,
                'theme' => $question->theme,
                'prompt' => $this->translation($question, $player)->prompt,
                'answers' => $this->translation($question, $player)->answers,
                'seconds' => intdiv($limit, 1000),
                'remaining_ms' => max(0, $limit - $this->elapsedMs($row)),
            ];
        });

        return $payload ?? throw new ConflictHttpException;
    }

    /**
     * Réponse du joueur à la question qui lui a été envoyée. Le temps est celui du serveur.
     * Une réponse hors délai est enregistrée comme temps écoulé ; la correction est renvoyée dans tous les cas.
     *
     * @return array<string, mixed>
     *
     * @throws ConflictHttpException Déjà répondu, question jamais envoyée, duel clos, ou partie abandonnée
     */
    public function answer(Duel $duel, Player $player, int $position, ?int $answerIndex): array
    {
        $payload = DB::transaction(function () use ($duel, $player, $position, $answerIndex) {
            $duel = $this->lock($duel);
            $row = $duel->state === 'playing'
                ? $duel->answers()->where('player_id', $player->id)->where('position', $position)->first()
                : null;

            $elapsed = $row ? $this->elapsedMs($row) : 0;
            $limit = $this->limitMs();

            // Revenu après le délai de reprise : sa partie est close, cette réponse ne compte plus.
            $abandoned = $elapsed > $limit + $this->settings->int('duel.resume_seconds') * 1000;

            if ($row === null || $row->answered_at !== null || $abandoned) {
                $this->settle($duel);

                return null;
            }

            $question = $this->questionAt($duel, $position);
            $timedOut = $answerIndex === null || $elapsed > $limit + $this->settings->int('duel.grace_ms');
            $correct = ! $timedOut && $answerIndex === $question->correct_index;
            $points = Scoring::points(
                $correct,
                $elapsed,
                $this->settings->int('duel.points'),
                $this->settings->int('duel.bonus_max'),
                $limit,
                $this->settings->int('duel.min_ms'),
            );

            $row->update([
                'answer_index' => $timedOut ? null : $answerIndex,
                'is_correct' => $correct,
                'elapsed_ms' => $elapsed,
                'points' => $points,
                'answered_at' => now(),
            ]);

            $side = $duel->sideOf($player->id);
            $duel->increment("score_{$side}", $points);
            Question::whereKey($question->id)->incrementEach(['plays_count' => 1, 'correct_count' => (int) $correct]);

            if ($duel->mode === 'live') {
                $this->announce(new OpponentProgressed($duel->id, $side, $position, $duel->{"score_{$side}"}));
            }

            $this->settle($duel);

            return [
                'position' => $position,
                'is_correct' => $correct,
                'timed_out' => $timedOut,
                'correct_index' => $question->correct_index,
                'explanation' => $this->translation($question, $player)->explanation,
                'points' => $points,
                'elapsed_ms' => $elapsed,
                'score' => $duel->{"score_{$side}"},
                'opponent_score' => $this->opponentScore($duel, $side, $position),
                'finished' => $duel->state === 'finished',
            ];
        });

        return $payload ?? throw new ConflictHttpException;
    }

    /**
     * Score de l'adversaire tel que le joueur peut le voir après $answered réponses. En différé, la partie
     * enregistrée « avance » avec lui. Nul sans adversaire (défi du jour, partie jouée seul).
     */
    public function opponentScore(Duel $duel, string $side, int $answered): ?int
    {
        return match (true) {
            $duel->mode === 'live' => $duel->{'score_'.($side === 'a' ? 'b' : 'a')},
            $duel->mode === 'async' && $duel->source_duel_id !== null => $this->recordedScore($duel, $answered),
            default => null,
        };
    }

    /** Constate les échéances dépassées et les abandons, et clôt le duel s'il y a lieu. */
    public function refresh(Duel $duel): Duel
    {
        return DB::transaction(function () use ($duel) {
            $duel = $this->lock($duel);
            $this->settle($duel);

            return $duel;
        });
    }

    /**
     * À appeler sous verrou. Pour chaque joueur présent :
     *  - une question ouverte dont l'échéance est passée devient un temps écoulé ;
     *  - après duel.resume_seconds sans activité, ses questions restantes deviennent des temps écoulés.
     * Puis le duel se clôt si tout le monde a fini.
     */
    private function settle(Duel $duel): void
    {
        if ($duel->state !== 'playing') {
            return;
        }

        $total = $duel->questions()->count();
        $limit = $this->limitMs();
        $now = now();

        foreach ($duel->livePlayerIds() as $playerId) {
            $rows = $duel->answers()->where('player_id', $playerId)->orderBy('position')->get();
            $last = $rows->last();
            $deadline = $last?->served_at->copy()->addMilliseconds($limit);
            $open = $last !== null && $last->answered_at === null;

            if ($open && $now->greaterThan($deadline->copy()->addMilliseconds($this->settings->int('duel.grace_ms')))) {
                $this->timeOut($duel, $last, $deadline);
                $open = false;
            }

            // L'inactivité se compte depuis la dernière réponse, ou depuis l'échéance de la dernière question.
            $lastActivity = $last === null ? $duel->updated_at : ($last->answered_at ?? $deadline);
            $finished = $rows->count() === $total && ! $open;

            if (! $finished && $now->greaterThan($lastActivity->copy()->addSeconds($this->settings->int('duel.resume_seconds')))) {
                for ($position = ($last->position ?? 0) + 1; $position <= $total; $position++) {
                    $duel->answers()->create([
                        'player_id' => $playerId, 'position' => $position, 'served_at' => $now, 'answered_at' => $now,
                        'elapsed_ms' => $limit, 'is_correct' => false, 'points' => 0,
                    ]);
                }
            }
        }

        $this->finishIfDone($duel, $total);
    }

    private function timeOut(Duel $duel, DuelAnswer $row, CarbonInterface $deadline): void
    {
        $row->update(['answered_at' => $deadline, 'elapsed_ms' => $this->limitMs(), 'is_correct' => false, 'points' => 0]);

        // La question a été montrée : elle compte dans le taux de réussite.
        Question::whereKey($this->questionAt($duel, $row->position)->id)->increment('plays_count');
    }

    private function finishIfDone(Duel $duel, int $total): void
    {
        foreach ($duel->livePlayerIds() as $playerId) {
            if ($duel->answers()->where('player_id', $playerId)->whereNotNull('answered_at')->count() < $total) {
                return;
            }
        }

        $decisive = $duel->questions()->wherePivot('decisive', true)->first();

        // Égalité en duel direct : une question décisive, une seule fois. Le duel reste en cours.
        if ($duel->mode === 'live' && $decisive === null && $duel->score_a === $duel->score_b && $this->addDecisive($duel, $total)) {
            return;
        }

        $this->finalize($duel, $decisive);
    }

    private function addDecisive(Duel $duel, int $total): bool
    {
        try {
            [$questionId] = $this->draw->draw(
                $duel->seed ^ 1,
                [$duel->playerA->locale, $duel->playerB->locale],
                count: 1,
                mix: [],
                exclude: $duel->questions()->pluck('questions.id')->all(),
            );
        } catch (ServiceUnavailableHttpException) {
            return false; // plus aucune question servable : l'égalité tient
        }

        $duel->questions()->attach($questionId, ['position' => $total + 1, 'decisive' => true]);

        return true;
    }

    private function finalize(Duel $duel, ?Question $decisive): void
    {
        if ($duel->mode === 'async' && $duel->source_duel_id !== null) {
            $duel->score_b = $this->recordedScore($duel);
        }

        // 1 : A gagne ; 0.5 : égalité ; 0 : B gagne ; nul : pas d'adversaire (défi du jour, partie jouée seul)
        $resultA = match (true) {
            $duel->player_b_id === null => null,
            $decisive !== null => $this->decisiveResult($duel, $decisive->pivot->position),
            default => (float) ((($duel->score_a <=> $duel->score_b) + 1) / 2),
        };

        $playerA = $duel->playerA;
        $playerB = $duel->playerB;

        if ($resultA !== null) {
            [$deltaA, $deltaB] = Scoring::elo($playerA->elo, $playerB->elo, $resultA, $this->settings->int('duel.elo_k'));

            $playerA->increment('elo', $deltaA);
            $duel->elo_delta_a = $deltaA;

            // En différé, la partie enregistrée ne rapporte et ne coûte rien à son auteur.
            if ($duel->mode === 'live') {
                $playerB->increment('elo', $deltaB);
                $duel->elo_delta_b = $deltaB;
            }
        }

        $duel->city_points_a = $this->creditCity($duel, $playerA, $duel->score_a);
        if ($duel->mode === 'live') {
            $duel->city_points_b = $this->creditCity($duel, $playerB, $duel->score_b);
        }

        // Une victoire donne une carte au vainqueur, s'il était là pour jouer.
        if ($resultA === 1.0) {
            $this->cards->award($duel, $playerA);
        } elseif ($resultA === 0.0 && $duel->mode === 'live') {
            $this->cards->award($duel, $playerB);
        }

        // Seul le défi du jour fait avancer la série, au jour du défi (pas à l'heure où il se termine).
        if ($duel->dailyChallenge !== null) {
            $day = $duel->dailyChallenge->played_on->toDateString();
            [$streak, $jokerUsedOn] = Streak::after(...$playerA->streak(), day: $day, jokersPerWeek: $this->settings->int('streak.jokers_per_week'));

            $playerA->forceFill(['streak_days' => $streak, 'streak_joker_used_on' => $jokerUsedOn, 'last_played_on' => $day])->save();
        }

        $duel->state = 'finished';
        $duel->finished_at = now();
        $duel->winner_id = match ($resultA) {
            1.0 => $duel->player_a_id,
            0.0 => $duel->player_b_id,
            default => null,
        };
        $duel->save();

        if ($duel->mode === 'live') {
            $this->announce(new DuelFinished($duel->id));
        }
    }

    /**
     * Diffuse un événement du duel une fois la transaction validée. Le temps réel est un confort : si la
     * diffusion échoue (serveur WebSocket arrêté), l'erreur est notée et la requête du joueur aboutit quand
     * même. La PWA retombe alors sur GET /duels/{id}.
     */
    private function announce(object $event): void
    {
        DB::afterCommit(fn () => rescue(fn () => event($event)));
    }

    /** Question décisive : la bonne réponse l'emporte ; à deux bonnes réponses, la plus rapide ; sinon égalité. */
    private function decisiveResult(Duel $duel, int $position): float
    {
        $answers = $duel->answers()->where('position', $position)->get()->keyBy('player_id');
        $a = $answers[$duel->player_a_id];
        $b = $answers[$duel->player_b_id];

        return match (true) {
            $a->is_correct && ! $b->is_correct => 1.0,
            $b->is_correct && ! $a->is_correct => 0.0,
            $a->is_correct && $b->is_correct => (float) ((($b->elapsed_ms <=> $a->elapsed_ms) + 1) / 2),
            default => 0.5,
        };
    }

    /** Points donnés à la ville du joueur. Hors saison active, ou pour un compte de l'équipe : rien. */
    private function creditCity(Duel $duel, Player $player, int $score): int
    {
        $city = config("duel.cities.{$player->city}");

        if ($duel->season_id === null || $player->is_staff || $city === null) {
            return 0;
        }

        $points = (int) round($score / $this->settings->int('duel.city_divisor'));

        DB::table('city_scores')->upsert(
            [[
                'season_id' => $duel->season_id, 'city' => $player->city, 'country' => $city['country'], 'kind' => $city['kind'],
                'points' => $points, 'created_at' => now(), 'updated_at' => now(),
            ]],
            ['season_id', 'city'],
            ['points' => DB::raw('city_scores.points + excluded.points'), 'updated_at'],
        );
        $this->leaderboards->forgetCities($duel->season_id);

        return $points;
    }

    /** Score de la partie enregistrée, jusqu'à une position donnée : en différé, l'adversaire « avance » avec le joueur. */
    private function recordedScore(Duel $duel, ?int $upTo = null): int
    {
        return (int) DuelAnswer::query()
            ->where('duel_id', $duel->source_duel_id)
            ->where('player_id', $duel->player_b_id)
            ->where('position', '<=', $upTo ?? $duel->questions()->count())
            ->sum('points');
    }

    private function lock(Duel $duel): Duel
    {
        return Duel::whereKey($duel->id)->lockForUpdate()->firstOrFail();
    }

    private function questionAt(Duel $duel, int $position): Question
    {
        return $duel->questions()->wherePivot('position', $position)->firstOrFail();
    }

    /** Texte dans la langue du joueur ; à défaut en français, puis dans la première langue disponible. */
    private function translation(Question $question, Player $player): QuestionTranslation
    {
        $translations = $question->translations;

        return $translations->firstWhere('locale', $player->locale)
            ?? $translations->firstWhere('locale', 'fr')
            ?? $translations->firstOrFail();
    }

    private function limitMs(): int
    {
        return $this->settings->int('duel.seconds') * 1000;
    }

    private function elapsedMs(DuelAnswer $row): int
    {
        return (int) $row->served_at->diffInMilliseconds(now());
    }
}
