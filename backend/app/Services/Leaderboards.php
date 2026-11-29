<?php

namespace App\Services;

use App\Models\Player;
use App\Models\Season;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Classements des villes et des joueurs. PostgreSQL est la seule source ; la lecture passe par le cache
 * de l'application (Redis en production) :
 *  - villes : gardé en cache jusqu'au prochain duel fini dans la saison, qui le vide ;
 *  - joueurs : chaque page vit PLAYERS_TTL secondes ; le rang du joueur connecté est toujours calculé à neuf.
 *
 * ponytail: pas de classement tenu à la main dans Redis (ensembles triés), donc rien qui puisse dériver
 * de la base. À reprendre si le test de charge du lot 4 montre que le calcul du rang pèse.
 */
class Leaderboards
{
    private const PAGE_SIZE = 20;

    private const PLAYERS_TTL = 30;

    private const VERSION_KEY = 'leaderboard:players:version';

    /**
     * Les villes d'une ligue (home : Bénin, diaspora), pour la saison active. Une ville sans point y figure à zéro.
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function cities(?Player $player, string $kind): array
    {
        $season = Season::active();

        $rows = Cache::rememberForever($this->citiesKey($season?->id, $kind), function () use ($season, $kind) {
            $points = $season === null
                ? collect()
                : DB::table('city_scores')->where('season_id', $season->id)->pluck('points', 'city');

            return collect(config('duel.cities'))
                ->filter(fn (array $city) => $city['kind'] === $kind)
                ->map(fn (array $city, string $name) => ['city' => $name, 'country' => $city['country'], 'points' => (int) ($points[$name] ?? 0)])
                ->values()
                // Points décroissants ; à égalité, ordre alphabétique.
                ->sort(fn (array $a, array $b) => [$b['points'], $a['city']] <=> [$a['points'], $b['city']])
                ->values()
                ->all();
        });

        return [
            'data' => array_map(
                fn (array $row, int $index) => ['rank' => $index + 1] + $row + ($player ? ['mine' => $row['city'] === $player->city] : []),
                $rows,
                array_keys($rows),
            ),
            'meta' => ['season' => $season ? ['name' => $season->name] : null, 'next_cursor' => null],
        ];
    }

    /**
     * Les joueurs par niveau décroissant, sans les comptes de l'équipe ni les joueurs suspendus.
     *
     * @param  array{0: int, 1: string}|null  $after  Dernier joueur de la page précédente : niveau, identifiant
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function players(Player $player, ?array $after = null): array
    {
        $key = 'leaderboard:players:'.Cache::get(self::VERSION_KEY, 1).':'.($after ? implode(':', $after) : 'first');

        $page = Cache::remember($key, self::PLAYERS_TTL, function () use ($after) {
            $rows = $this->ranked()
                ->when($after, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('elo', '<', $after[0])
                    ->orWhere(fn (Builder $query) => $query->where('elo', $after[0])->where('id', '>', $after[1]))))
                ->orderByDesc('elo')->orderBy('id')
                ->limit(self::PAGE_SIZE + 1)
                ->get(['id', 'nickname', 'city', 'elo']);

            return [
                'rows' => $rows->take(self::PAGE_SIZE)->map(fn ($row) => (array) $row)->all(),
                'more' => $rows->count() > self::PAGE_SIZE,
                // Rang du premier joueur de la page : combien le précèdent.
                'offset' => $after ? $this->ahead($after[0], $after[1], inclusive: true) : 0,
            ];
        });

        $last = end($page['rows']);
        $ranked = ! $player->is_staff && $player->status === 'active';

        return [
            'data' => array_map(fn (array $row, int $index) => [
                'rank' => $page['offset'] + $index + 1, 'nickname' => $row['nickname'], 'city' => $row['city'],
                'elo' => (int) $row['elo'], 'me' => $row['id'] === $player->id,
            ], $page['rows'], array_keys($page['rows'])),
            'meta' => [
                'season' => ($season = Season::active()) ? ['name' => $season->name] : null,
                'me' => $ranked ? ['rank' => $this->ahead($player->elo, $player->id) + 1, 'elo' => $player->elo] : null,
                'next_cursor' => $page['more'] ? self::encodeCursor([(int) $last['elo'], $last['id']]) : null,
            ],
        ];
    }

    /** Un duel de la saison vient de créditer une ville : ses deux ligues sont à recalculer. */
    public function forgetCities(?int $seasonId): void
    {
        Cache::forget($this->citiesKey($seasonId, 'home'));
        Cache::forget($this->citiesKey($seasonId, 'diaspora'));
    }

    /** Vide tout : les classements seront recalculés depuis la base à la prochaine lecture. */
    public function rebuild(): void
    {
        $this->forgetCities(Season::active()?->id);
        $this->forgetCities(null);
        Cache::forever(self::VERSION_KEY, (int) Cache::get(self::VERSION_KEY, 1) + 1);
    }

    /** @param  array{0: int, 1: string}  $position */
    public static function encodeCursor(array $position): string
    {
        return rtrim(strtr(base64_encode(json_encode($position)), '+/', '-_'), '=');
    }

    /** @return array{0: int, 1: string}|null Nul si le curseur est illisible */
    public static function decodeCursor(string $cursor): ?array
    {
        $position = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);

        return is_array($position) && count($position) === 2 && is_int($position[0]) && is_string($position[1])
            ? [$position[0], $position[1]]
            : null;
    }

    /** Nombre de joueurs classés devant un niveau et un identifiant donnés. */
    private function ahead(int $elo, string $id, bool $inclusive = false): int
    {
        return $this->ranked()
            ->where(fn (Builder $query) => $query
                ->where('elo', '>', $elo)
                ->orWhere(fn (Builder $query) => $query->where('elo', $elo)->where('id', $inclusive ? '<=' : '<', $id)))
            ->count();
    }

    private function ranked(): Builder
    {
        return DB::table('players')->where('is_staff', false)->where('status', 'active')->whereNull('deleted_at');
    }

    private function citiesKey(?int $seasonId, string $kind): string
    {
        return 'leaderboard:cities:'.($seasonId ?? 'none').":{$kind}";
    }
}
