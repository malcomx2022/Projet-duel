<?php

namespace App\Services;

use App\Exceptions\DuelInProgress;
use App\Models\DailyChallenge;
use App\Models\Duel;
use App\Models\Player;
use App\Models\Season;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Défi du jour : daily.questions questions, les mêmes pour tous les joueurs d'un même jour de Cotonou,
 * jouables une fois. Le tirage est figé à la première demande du jour : une question publiée ou retirée
 * ensuite ne le change pas. Il se joue par le moteur du duel, seul.
 */
class DailyChallenges
{
    private const LEADERBOARD_SIZE = 10;

    public function __construct(private Settings $settings, private QuestionDraw $draw, private DuelEngine $engine) {}

    /** Le jour du jeu, à l'heure de Cotonou. */
    public function day(): string
    {
        return now(config('duel.timezone'))->toDateString();
    }

    /**
     * @throws DuelInProgress Le défi du jour est commencé, pas fini : la PWA le reprend
     * @throws ConflictHttpException Le défi du jour est déjà joué
     */
    public function start(Player $player): Duel
    {
        $duel = DB::transaction(function () use ($player) {
            $challenge = $this->today();
            $existing = Duel::where('daily_challenge_id', $challenge->id)->where('player_a_id', $player->id)->first();

            // Refus rendu, pas levé : levé ici, il annulerait la clôture que refresh vient de faire.
            if ($existing !== null) {
                return $this->engine->refresh($existing)->state === 'playing'
                    ? new DuelInProgress($existing->id)
                    : new ConflictHttpException;
            }

            try {
                $duel = Duel::create([
                    'mode' => 'daily', 'state' => 'playing', 'player_a_id' => $player->id,
                    // Graine propre à chaque joueur : l'ordre des réponses en dépend (DuelEngine::answerOrder). Les
                    // questions, elles, sont celles du jour (question_ids).
                    'daily_challenge_id' => $challenge->id, 'seed' => random_int(1, PHP_INT_MAX),
                    'season_id' => Season::active()?->id,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new ConflictHttpException; // deux demandes au même instant : la base garde la première
            }

            foreach ($challenge->question_ids as $index => $questionId) {
                $duel->questions()->attach($questionId, ['position' => $index + 1]);
            }

            return $duel;
        });

        return $duel instanceof ConflictHttpException ? throw $duel : $duel;
    }

    /**
     * État du défi pour le joueur, série et classement du jour.
     *
     * @return array<string, mixed>
     */
    public function summary(Player $player): array
    {
        $day = $this->day();
        $challenge = DailyChallenge::where('played_on', $day)->where('country', config('duel.country'))->first();
        $duel = $challenge ? Duel::where('daily_challenge_id', $challenge->id)->where('player_a_id', $player->id)->first() : null;

        if ($duel?->state === 'playing') {
            $duel = $this->engine->refresh($duel); // clôt le défi abandonné en route
        }

        $player->refresh();
        $jokers = $this->settings->int('streak.jokers_per_week');
        [$lastPlayedOn, $streak, $jokerUsedOn] = $player->streak();

        return [
            'date' => $day,
            'questions_count' => $this->settings->int('daily.questions'),
            'played' => $duel !== null,
            'duel_id' => $duel?->id,
            'streak_days' => Streak::current($lastPlayedOn, $streak, $jokerUsedOn, $day, $jokers),
            'joker_available' => Streak::jokerAvailable($jokerUsedOn, $day, $jokers),
            'me' => $duel?->state === 'finished'
                ? ['rank' => $player->is_staff ? null : $this->rankOf($duel), 'score' => $duel->score_a]
                : null,
            'leaderboard' => $challenge ? $this->leaderboard($challenge) : [],
        ];
    }

    /** Le défi d'aujourd'hui, tiré à la première demande. */
    private function today(): DailyChallenge
    {
        $key = ['played_on' => $this->day(), 'country' => config('duel.country')];

        if ($challenge = DailyChallenge::where($key)->first()) {
            return $challenge;
        }

        // insertOrIgnore : si un autre joueur vient de créer le défi, on garde le sien sans faire échouer la transaction.
        DailyChallenge::insertOrIgnore($key + [
            'question_ids' => json_encode($this->drawFor($key['played_on'])), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DailyChallenge::where($key)->firstOrFail();
    }

    /**
     * Questions traduites dans toutes les langues actives, pour que tous les joueurs aient les mêmes.
     * Si la banque n'y suffit pas, en français seulement : les autres langues liront le texte français.
     *
     * @return list<int>
     */
    private function drawFor(string $day): array
    {
        $arguments = ['event' => Season::active()?->event, 'count' => $this->settings->int('daily.questions'), 'mix' => []];

        try {
            return $this->draw->draw($this->seed($day), $this->settings->get('locales', config('duel.locales')), ...$arguments);
        } catch (ServiceUnavailableHttpException) {
            return $this->draw->draw($this->seed($day), ['fr'], ...$arguments);
        }
    }

    private function seed(string $day): int
    {
        return (int) str_replace('-', '', $day); // 2026-12-28 → 20261228
    }

    /**
     * Meilleurs scores du jour, sans les comptes de l'équipe ni les joueurs suspendus. À score égal,
     * le premier à avoir fini passe devant.
     *
     * @return list<array{rank: int, nickname: string, city: string, score: int}>
     */
    private function leaderboard(DailyChallenge $challenge): array
    {
        return $this->ranked($challenge)
            ->orderByDesc('duels.score_a')->orderBy('duels.finished_at')->orderBy('duels.id')
            ->limit(self::LEADERBOARD_SIZE)
            ->get(['players.nickname', 'players.city', 'duels.score_a'])
            ->values()
            ->map(fn ($row, int $index) => [
                'rank' => $index + 1, 'nickname' => $row->nickname, 'city' => $row->city, 'score' => (int) $row->score_a,
            ])
            ->all();
    }

    private function rankOf(Duel $duel): int
    {
        return 1 + $this->ranked(DailyChallenge::findOrFail($duel->daily_challenge_id))
            ->where(fn ($query) => $query
                ->where('duels.score_a', '>', $duel->score_a)
                ->orWhere(fn ($query) => $query->where('duels.score_a', $duel->score_a)->where('duels.finished_at', '<', $duel->finished_at)))
            ->count();
    }

    private function ranked(DailyChallenge $challenge)
    {
        return DB::table('duels')
            ->join('players', 'players.id', '=', 'duels.player_a_id')
            ->where('duels.daily_challenge_id', $challenge->id)
            ->where('duels.state', 'finished')
            ->whereNull('duels.deleted_at')
            ->where('players.is_staff', false)
            ->where('players.status', 'active')
            ->whereNull('players.deleted_at');
    }
}
