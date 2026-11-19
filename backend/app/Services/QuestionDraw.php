<?php

namespace App\Services;

use App\Models\Question;
use App\Models\QuestionTranslation;
use Illuminate\Support\Facades\Log;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Tire les questions d'un duel. Même graine et même banque : même tirage, dans le même ordre.
 *
 * Règles (valeurs dans settings) : questions publiées, valides au jour de Cotonou, traduites dans chaque langue
 * demandée ; répartition par difficulté (duel.mix) ; au moins duel.min_themes thèmes ; duel.event_share %
 * de questions de l'événement de la saison, visés sans être garantis.
 *
 * Quand la banque est trop petite, on relâche dans l'ordre : la part d'événement, le nombre de thèmes,
 * la répartition des difficultés. Sous le nombre de questions demandé : 503.
 */
class QuestionDraw
{
    public const STRICT = 0;

    public const WITHOUT_EVENT_SHARE = 1;

    public const WITHOUT_MIN_THEMES = 2;

    public const WITHOUT_MIX = 3;

    /** Niveau de repli du dernier tirage : une des constantes ci-dessus. */
    public int $level = self::STRICT;

    public function __construct(private Settings $settings) {}

    /**
     * @param  list<string>  $locales  Langues de tous les joueurs du duel
     * @param  string|null  $event  Événement de la saison active (seasons.event)
     * @param  list<int>|null  $mix  Nombre de questions faciles, moyennes, difficiles ; duel.mix par défaut
     * @param  list<int>  $exclude  Questions à écarter (celles déjà dans le duel, pour la question décisive)
     * @return list<int> Identifiants des questions, dans l'ordre du duel
     */
    public function draw(int $seed, array $locales, ?string $event = null, ?int $count = null, ?array $mix = null, array $exclude = []): array
    {
        $count ??= (int) $this->settings->get('duel.questions', 7);
        $mix ??= $this->settings->get('duel.mix', [2, 3, 2]);
        $minThemes = min($count, (int) $this->settings->get('duel.min_themes', 4));
        $eventTarget = $event === null ? 0 : (int) round($count * $this->settings->get('duel.event_share', 40) / 100);

        $random = new Randomizer(new Xoshiro256StarStar($seed));
        $pool = $random->shuffleArray($this->candidates($locales, $exclude));

        if (count($pool) < $count) {
            Log::alert('Banque de questions insuffisante pour un tirage.', ['servables' => count($pool), 'demandées' => $count, 'langues' => $locales]);

            throw new ServiceUnavailableHttpException;
        }

        // [2, 3, 2] donne les cases [1, 1, 2, 2, 2, 3, 3] ; une répartition qui ne fait pas le compte est ignorée.
        $slots = [];
        foreach (array_values($mix) as $index => $number) {
            array_push($slots, ...array_fill(0, $number, $index + 1));
        }
        $anyDifficulty = array_fill(0, $count, null);
        if (count($slots) !== $count) {
            $slots = $anyDifficulty;
        }

        $attempts = [
            self::STRICT => [$slots, $eventTarget, true],
            self::WITHOUT_EVENT_SHARE => [$slots, 0, true],
            self::WITHOUT_MIN_THEMES => [$slots, 0, false],
            self::WITHOUT_MIX => [$anyDifficulty, 0, false],
        ];

        foreach ($attempts as $level => [$wanted, $target, $themesRequired]) {
            $picked = $this->pick($pool, $wanted, $event, $target);

            if ($picked === null || ($themesRequired && count(array_unique(array_column($picked, 'theme'))) < $minThemes)) {
                continue;
            }

            if ($level !== self::STRICT) {
                Log::warning('Tirage en repli : la banque ne permet pas un tirage complet.', ['niveau' => $level, 'servables' => count($pool)]);
            }
            $this->level = $level;

            return $random->shuffleArray(array_column($picked, 'id'));
        }

        // Inatteignable : sans contrainte, une banque d'au moins $count questions donne toujours un tirage.
        throw new ServiceUnavailableHttpException;
    }

    /**
     * Questions servables aujourd'hui dans toutes les langues demandées, triées par identifiant
     * pour que le mélange ne dépende que de la graine.
     *
     * @param  list<string>  $locales
     * @return list<array{id: int, theme: string, difficulty: int, event: ?string}>
     */
    private function candidates(array $locales, array $exclude = []): array
    {
        $today = now(config('duel.timezone'))->toDateString();
        $locales = array_values(array_unique($locales));

        return Question::query()
            ->where('status', 'published')
            ->where('country', config('duel.country'))
            ->whereNotIn('id', $exclude)
            ->where(fn ($query) => $query->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today))
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today))
            ->whereIn('id', QuestionTranslation::query()
                ->select('question_id')
                ->whereIn('locale', $locales)
                ->groupBy('question_id')
                ->havingRaw('count(distinct locale) = ?', [count($locales)]))
            ->orderBy('id')
            ->get(['id', 'theme', 'difficulty', 'event'])
            ->map(fn (Question $question) => $question->only(['id', 'theme', 'difficulty', 'event']))
            ->all();
    }

    /**
     * Remplit les cases une à une. À chaque case, on préfère dans l'ordre : ce qui rapproche de la part
     * d'événement, un thème pas encore tiré, puis l'ordre du mélange.
     *
     * ponytail: choix glouton, case par case. Il peut manquer un tirage à 4 thèmes qui existait ; le repli
     * suivant le rattrape avec moins de thèmes. Passer à une recherche exhaustive si les replis de niveau 2
     * apparaissent au journal alors que la banque est grande.
     *
     * @param  list<array{id: int, theme: string, difficulty: int, event: ?string}>  $pool
     * @param  list<int|null>  $slots  Difficulté voulue pour chaque case, nul pour « peu importe »
     * @return list<array{id: int, theme: string, difficulty: int, event: ?string}>|null Nul si une case reste vide
     */
    private function pick(array $pool, array $slots, ?string $event, int $eventTarget): ?array
    {
        $picked = [];
        $themes = [];
        $eventCount = 0;

        foreach ($slots as $difficulty) {
            $best = null;
            $bestRank = null;

            foreach ($pool as $order => $question) {
                if (isset($picked[$question['id']]) || ($difficulty !== null && $question['difficulty'] !== $difficulty)) {
                    continue;
                }

                $isEvent = $event !== null && $question['event'] === $event;
                $rank = [
                    // Tant que la part n'est pas atteinte on veut une question d'événement, ensuite une permanente.
                    $eventTarget > 0 && $isEvent !== ($eventCount < $eventTarget) ? 1 : 0,
                    isset($themes[$question['theme']]) ? 1 : 0,
                    $order,
                ];

                if ($bestRank === null || $rank < $bestRank) {
                    $best = $question;
                    $bestRank = $rank;
                }
            }

            if ($best === null) {
                return null;
            }

            $picked[$best['id']] = $best;
            $themes[$best['theme']] = true;
            $eventCount += $event !== null && $best['event'] === $event ? 1 : 0;
        }

        return array_values($picked);
    }
}
