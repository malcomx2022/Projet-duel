<?php

namespace App\Services;

use App\Models\Duel;
use App\Models\Player;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cartes à collectionner. Une victoire donne une carte que le joueur n'a pas ; les cartes exclusives
 * ne se gagnent qu'en parcours (lot 6). Rien ne s'achète, rien ne se mise.
 */
class Cards
{
    /**
     * Le carnet du joueur : toutes les cartes, possédées ou non.
     *
     * @return list<array<string, mixed>>
     */
    public function all(Player $player): array
    {
        $names = $this->names($player->locale);

        return DB::table('cards')
            ->leftJoin('player_cards', fn ($join) => $join
                ->on('player_cards.card_id', '=', 'cards.id')
                ->where('player_cards.player_id', $player->id))
            ->orderBy('cards.id')
            ->get(['cards.id', 'cards.code', 'cards.icon', 'cards.exclusive', 'player_cards.earned_at'])
            ->map(fn ($card) => [
                'code' => $card->code,
                'icon' => $card->icon,
                'name' => $names[$card->id] ?? $card->code,
                'exclusive' => (bool) $card->exclusive,
                'owned' => $card->earned_at !== null,
                'earned_at' => $card->earned_at === null ? null : Carbon::parse($card->earned_at)->utc()->toIso8601ZuluString(),
            ])
            ->all();
    }

    /**
     * Donne au vainqueur une carte non exclusive qu'il n'a pas. Le choix vient de la graine du duel :
     * il est reproductible, et le joueur ne peut pas le rejouer pour en avoir une autre.
     */
    public function award(Duel $duel, Player $player): void
    {
        $available = DB::table('cards')
            ->where('exclusive', false)
            ->whereNotIn('id', DB::table('player_cards')->select('card_id')->where('player_id', $player->id))
            ->orderBy('id')
            ->pluck('id');

        if ($available->isEmpty()) {
            return; // il les a toutes
        }

        DB::table('player_cards')->insert([
            'player_id' => $player->id,
            'card_id' => $available[$duel->seed % $available->count()],
            'duel_id' => $duel->id,
            'earned_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Donne au joueur une carte désignée (étape d'un parcours), s'il ne l'a pas : rien n'est tiré au sort.
     *
     * @return array{code: string, icon: string, name: string}|null Nul s'il l'avait déjà
     */
    public function grant(Player $player, int $cardId): ?array
    {
        // La contrainte unique (joueur, carte) fait foi : deux validations simultanées ne donnent qu'une carte.
        $given = DB::table('player_cards')->insertOrIgnore([
            'player_id' => $player->id, 'card_id' => $cardId,
            'earned_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $card = $given ? DB::table('cards')->find($cardId, ['id', 'code', 'icon']) : null;

        return $card === null ? null : [
            'code' => $card->code, 'icon' => $card->icon, 'name' => $this->names($player->locale)[$card->id] ?? $card->code,
        ];
    }

    /**
     * La carte que ce joueur a gagnée dans ce duel, pour l'écran de résultat.
     *
     * @return array{code: string, icon: string, name: string}|null
     */
    public function wonIn(Duel $duel, Player $player): ?array
    {
        $card = DB::table('player_cards')
            ->join('cards', 'cards.id', '=', 'player_cards.card_id')
            ->where('player_cards.duel_id', $duel->id)
            ->where('player_cards.player_id', $player->id)
            ->first(['cards.id', 'cards.code', 'cards.icon']);

        return $card === null ? null : [
            'code' => $card->code, 'icon' => $card->icon, 'name' => $this->names($player->locale)[$card->id] ?? $card->code,
        ];
    }

    /**
     * Noms des cartes dans la langue du joueur, en français à défaut.
     *
     * @return Collection<int, string> Nom par identifiant de carte
     */
    private function names(string $locale): Collection
    {
        return DB::table('card_translations')
            ->whereIn('locale', ['fr', $locale])
            ->get(['card_id', 'locale', 'name'])
            ->sortBy(fn ($row) => $row->locale === $locale ? 1 : 0) // la langue du joueur en dernier : elle l'emporte
            ->pluck('name', 'card_id');
    }
}
