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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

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
    /**
     * @var array<string, int> Nombre de questions par duel, le temps de cette instance (voir total).
     *                         Ne jamais déclarer le moteur en service partagé (singleton) : ce compte se périmerait
     *                         d'une requête à l'autre, et la question décisive ajoutée ailleurs ne serait pas vue.
     */
    private array $totals = [];

    public function __construct(
        private Settings $settings,
        private QuestionDraw $draw,
        private Cards $cards,
        private Leaderboards $leaderboards,
        private AntiCheat $antiCheat,
        private Analytics $analytics,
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
            $rows = $this->settle($duel);

            if ($duel->state !== 'playing') {
                return null;
            }

            // Les réponses du joueur viennent d'être lues par settle : pas de seconde lecture.
            $row = ($rows[$player->id] ?? collect())->last();

            if ($row === null || $row->answered_at !== null) {
                $position = ($row->position ?? 0) + 1;

                if ($position > $this->total($duel)) {
                    return null;
                }

                $row = $duel->answers()->create(['player_id' => $player->id, 'position' => $position, 'served_at' => now()]);
            }

            $question = $this->questionAt($duel, $row->position);
            $limit = $this->limitMs();

            return [
                'position' => $row->position,
                'total' => $this->total($duel),
                'decisive' => (bool) $question->pivot->decisive,
                'question_id' => $question->id,
                'theme' => $question->theme,
                'prompt' => $this->translation($question, $player)->prompt,
                'answers' => array_map(
                    fn (int $original) => $this->translation($question, $player)->answers[$original],
                    $this->answerOrder($duel, $row->position),
                ),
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
            // Le joueur désigne une réponse par sa place à l'écran ; on la ramène à son indice d'origine.
            $order = $this->answerOrder($duel, $position);
            $chosen = $timedOut ? null : $order[$answerIndex];
            $correct = $chosen === $question->correct_index;
            $decisive = (bool) $question->pivot->decisive;
            // La question décisive départage, elle ne s'ajoute pas au score.
            $points = $decisive ? 0 : Scoring::points(
                $correct,
                $elapsed,
                $this->settings->int('duel.points'),
                $this->settings->int('duel.bonus_max'),
                $limit,
                $this->settings->int('duel.min_ms'),
            );

            // Arrivée après l'échéance et la tolérance : notée comme timeOut, au plafond, pour que le temps total
            // (départage des tournois) ne dépende pas du retard.
            $late = $elapsed > $limit + $this->settings->int('duel.grace_ms');

            $row->update([
                'answer_index' => $chosen,
                'is_correct' => $correct,
                'elapsed_ms' => $late ? $limit : $elapsed,
                'points' => $points,
                'answered_at' => $late ? $row->served_at->copy()->addMilliseconds($limit) : now(),
            ]);

            $side = $duel->sideOf($player->id);
            $duel->increment("score_{$side}", $points);
            $this->countPlay($question->id, $correct);

            if ($duel->mode === 'live') {
                $this->announce(new OpponentProgressed($duel->id, $side, $position, $duel->{"score_{$side}"}));
            }

            $this->settle($duel);

            return [
                'position' => $position,
                'is_correct' => $correct,
                'timed_out' => $timedOut,
                'correct_index' => array_search($question->correct_index, $order, true),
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
     * Ordre dans lequel les quatre réponses d'une question sont montrées dans ce duel. Il change d'un duel
     * et d'une question à l'autre : « toujours la première réponse » ne gagne rien, même si le fichier de
     * contenu range souvent la bonne en tête. Il se déduit de la graine, donc deux joueurs d'un même duel
     * voient le même ordre.
     *
     * @return list<int> Indices d'origine des réponses, dans l'ordre affiché
     */
    public function answerOrder(Duel $duel, int $position): array
    {
        return (new Randomizer(new Xoshiro256StarStar($duel->seed ^ ($position * 0x9E3779B1))))->shuffleArray([0, 1, 2, 3]);
    }

    /**
     * Score de l'adversaire tel que le joueur peut le voir après $answered réponses. En différé, la partie
     * enregistrée « avance » avec lui. Nul sans adversaire (défi du jour, partie jouée seul).
     */
    public function opponentScore(Duel $duel, string $side, int $answered): ?int
    {
        return match (true) {
            $duel->mode === 'live' => $duel->{'score_'.($side === 'a' ? 'b' : 'a')},
            $duel->source_duel_id !== null => $this->recordedScore($duel, $answered),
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
     *
     * Une seule lecture des réponses du duel sert à tout (test de charge du lot 4) ; elle est rendue, à jour,
     * à l'appelant.
     *
     * @return array<string, Collection<int, DuelAnswer>> Réponses de chaque joueur présent, par position
     */
    private function settle(Duel $duel): array
    {
        if ($duel->state !== 'playing') {
            return [];
        }

        $total = $this->total($duel);
        $limit = $this->limitMs();
        $now = now();
        $playerIds = $duel->livePlayerIds();
        $all = $duel->answers()->whereIn('player_id', $playerIds)->orderBy('position')->get()->groupBy('player_id');
        $byPlayer = [];
        $everyoneDone = true;

        foreach ($playerIds as $playerId) {
            $rows = $byPlayer[$playerId] = $all->get($playerId, new Collection);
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

            // Ne lui reste que la question décisive : elle n'existe que depuis son ajout (addDecisive touche le
            // duel). Comptée depuis sa dernière réponse, elle serait perdue avant même d'être servie.
            $decisiveOnly = $duel->mode === 'live' && ! $open && $rows->count() === $total - 1
                && $duel->updated_at->greaterThan($lastActivity)
                && $duel->questions()->wherePivot('position', $total)->wherePivot('decisive', true)->exists();
            if ($decisiveOnly) {
                $lastActivity = $duel->updated_at;
            }

            $resume = $this->settings->int('duel.resume_seconds');
            $idle = $now->greaterThan($lastActivity->copy()->addSeconds($resume));
            // Une partie a aussi une durée maximale : laisser filer chaque question en revenant juste avant
            // le délai de reprise tiendrait l'adversaire en attente un quart d'heure.
            $overtime = ! $decisiveOnly && $rows->isNotEmpty() && $now->greaterThan($rows->first()->served_at->copy()
                ->addMilliseconds($total * ($limit + $this->settings->int('duel.grace_ms')))
                ->addSeconds($resume));

            if (! $finished && ($idle || $overtime)) {
                if ($open) {
                    $this->timeOut($duel, $last, $deadline);
                }

                for ($position = ($last->position ?? 0) + 1; $position <= $total; $position++) {
                    $rows->push($duel->answers()->create([
                        'player_id' => $playerId, 'position' => $position, 'served_at' => $now, 'answered_at' => $now,
                        'elapsed_ms' => $limit, 'is_correct' => false, 'points' => 0,
                    ]));
                }

                $finished = true;
            }

            $everyoneDone = $everyoneDone && $finished;
        }

        // Fini : toutes ses questions servies, la dernière close. Une question n'est servie qu'une fois la
        // précédente close, donc « toutes servies et la dernière close » vaut « toutes closes ».
        if ($everyoneDone) {
            $this->finishIfDone($duel, $total);
        }

        return $byPlayer;
    }

    private function timeOut(Duel $duel, DuelAnswer $row, CarbonInterface $deadline): void
    {
        $row->update(['answered_at' => $deadline, 'elapsed_ms' => $this->limitMs(), 'is_correct' => false, 'points' => 0]);

        // La question a été montrée : elle compte dans le taux de réussite.
        $this->countPlay($this->questionAt($duel, $row->position)->id, false);
    }

    /**
     * Statistique de la question, après le COMMIT du duel et dans sa propre transaction. Test de charge du lot 4 :
     * dans la transaction du duel, la ligne de la question restait verrouillée jusqu'à l'écriture du COMMIT sur
     * disque, et tous les joueurs sur la même question faisaient la queue (jusqu'à 1,2 s). Une panne de PostgreSQL
     * peut perdre les derniers comptes : c'est une statistique.
     */
    private function countPlay(int $questionId, bool $correct): void
    {
        DB::afterCommit(fn () => DB::transaction(function () use ($questionId, $correct) {
            DB::statement('set local synchronous_commit = off');
            Question::whereKey($questionId)->incrementEach(['plays_count' => 1, 'correct_count' => (int) $correct]);
        }));
    }

    /** À appeler quand chaque joueur présent a clos toutes ses questions (voir settle). */
    private function finishIfDone(Duel $duel, int $total): void
    {
        $decisive = $duel->questions()->wherePivot('decisive', true)->first();

        // Égalité en duel direct : une question décisive, une seule fois. Le duel reste en cours.
        // Sauf si un joueur a abandonné : ses questions closes d'office portent la même heure d'envoi et de clôture.
        $abandoned = $duel->answers()->whereColumn('served_at', 'answered_at')->exists();

        if ($duel->mode === 'live' && $decisive === null && ! $abandoned && $duel->score_a === $duel->score_b && $this->addDecisive($duel, $total)) {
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
        $duel->touch(); // heure d'ajout : l'inactivité du joueur qui attend la décisive se compte d'ici (voir settle)
        unset($this->totals[$duel->id]);

        return true;
    }

    private function finalize(Duel $duel, ?Question $decisive): void
    {
        if ($duel->source_duel_id !== null) {
            $duel->score_b = $this->recordedScore($duel);
        }

        // Un défi relevé par lien est un jeu entre amis : il a un vainqueur, mais ne rapporte ni niveau, ni carte,
        // ni points de ville. Sinon un second compte, qui perd exprès, offrirait des victoires à volonté.
        // De même la partie d'un tournoi (lot 8) : seul son classement compte, pour le lot.
        $ranked = ! in_array($duel->mode, ['challenge', 'tournament'], true);

        // 1 : A gagne ; 0.5 : égalité ; 0 : B gagne ; nul : pas d'adversaire (défi du jour, partie jouée seul)
        $resultA = match (true) {
            $duel->player_b_id === null => null,
            $decisive !== null => $this->decisiveResult($duel, $decisive->pivot->position),
            default => (float) ((($duel->score_a <=> $duel->score_b) + 1) / 2),
        };

        $playerA = $duel->playerA;
        $playerB = $duel->playerB;

        if ($resultA !== null && $ranked) {
            [$deltaA, $deltaB] = Scoring::elo($playerA->elo, $playerB->elo, $resultA, $this->settings->int('duel.elo_k'));

            $playerA->increment('elo', $deltaA);
            $duel->elo_delta_a = $deltaA;

            // En différé, la partie enregistrée ne rapporte et ne coûte rien à son auteur.
            if ($duel->mode === 'live') {
                $playerB->increment('elo', $deltaB);
                $duel->elo_delta_b = $deltaB;
            }
        }

        // La ville créditée est retenue : une annulation la débite, même si le joueur a changé de ville depuis.
        // Les villes sont créditées par ordre de nom, quel que soit le côté : deux duels Ouidah-Paris et Paris-Ouidah
        // clos au même instant s'attendraient sinon l'un l'autre, et PostgreSQL en ferait échouer un.
        $sides = $duel->mode === 'live' ? ['a' => $playerA, 'b' => $playerB] : ['a' => $playerA];
        uasort($sides, fn (Player $one, Player $other): int => $one->city <=> $other->city);

        foreach ($sides as $side => $player) {
            $points = $ranked ? $this->creditCity($duel, $player, $duel->{"score_{$side}"}) : 0;
            $duel->{"city_points_{$side}"} = $points;
            $duel->{"city_{$side}"} = $points > 0 ? $player->city : null;
        }

        // Une victoire donne une carte au vainqueur, s'il était là pour jouer.
        if (! $ranked) {
            // défi par lien : pas de carte
        } elseif ($resultA === 1.0) {
            $this->cards->award($duel, $playerA);
        } elseif ($resultA === 0.0 && $duel->mode === 'live') {
            $this->cards->award($duel, $playerB);
        }

        // Seul le défi du jour fait avancer la série, au jour du défi (pas à l'heure où il se termine).
        // Un défi d'un jour passé, clos en retard, ne fait pas reculer la série.
        $day = $duel->dailyChallenge?->played_on->toDateString();

        if ($day !== null && ($playerA->last_played_on === null || $playerA->last_played_on->toDateString() <= $day)) {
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

        // Le duel est clos : une alerte éventuelle attend la décision de l'équipe, sans rien bloquer.
        // La détection tourne dans son propre point de sauvegarde : si elle échoue (réglage manquant, erreur SQL),
        // l'erreur est notée et la réponse du joueur aboutit quand même.
        try {
            DB::transaction(fn () => $this->antiCheat->inspect($duel));
        } catch (Throwable $failure) {
            report($failure);
        }

        if ($duel->mode === 'live') {
            $this->announce(new DuelFinished($duel->id));
        }

        $this->analytics->duelFinished($duel);

        // Webhooks des partenaires (lot 7) : des scores, jamais un joueur ni sa ville.
        app(Webhooks::class)->dispatch('duel.completed', [
            'id' => $duel->id, 'mode' => $duel->mode,
            'score_a' => $duel->score_a, 'score_b' => $duel->score_b,
            'outcome' => match ($resultA) {
                1.0 => 'a', 0.0 => 'b', 0.5 => 'draw', default => null,
            },
        ]);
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
        // Après validation : vidé plus tôt, une lecture simultanée remettrait l'ancien classement en cache.
        DB::afterCommit(fn () => $this->leaderboards->forgetCities($duel->season_id));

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

    /** Nombre de questions du duel, compté une fois par requête. Seule la question décisive le change. */
    private function total(Duel $duel): int
    {
        return $this->totals[$duel->id] ??= $duel->questions()->count();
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
