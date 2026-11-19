<?php

namespace App\Services;

use App\Models\Season;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Vie d'une saison dans l'administration : Brouillon → Programmée → Active → Terminée.
 * Qui a le droit de faire quoi est dans SeasonPolicy ; ici, ce que chaque étape écrit.
 */
class Seasons
{
    /** Niveau de départ d'un joueur, et de tous les joueurs à chaque nouvelle saison (valeur par défaut de players.elo). */
    public const BASE_ELO = 1200;

    public function __construct(private Leaderboards $leaderboards) {}

    /** Une autre saison du même pays couvre-t-elle au moins un jour de cette période ? */
    public function overlaps(string $startsOn, string $endsOn, ?int $except = null): bool
    {
        // Le formulaire peut envoyer une date avec l'heure : seul le jour compte.
        return Season::query()
            ->where('country', config('duel.country'))
            ->whereDate('starts_on', '<=', substr($endsOn, 0, 10))
            ->whereDate('ends_on', '>=', substr($startsOn, 0, 10))
            ->when($except, fn ($query) => $query->whereKeyNot($except))
            ->exists();
    }

    /** Brouillon → Programmée : la saison s'annonce dans le jeu (Season::current). */
    public function schedule(Season $season): void
    {
        $season->forceFill(['status' => 'scheduled'])->save();
    }

    /**
     * Programmée → Active : les duels créditent désormais ses villes.
     *
     * @throws DomainException Une autre saison est déjà active
     */
    public function activate(Season $season): void
    {
        if (Season::where('status', 'active')->where('country', $season->country)->whereKeyNot($season->id)->exists()) {
            throw new DomainException(__('admin.seasons.already_active'));
        }

        $season->forceFill(['status' => 'active'])->save();

        // Le classement des villes est rangé par saison active : celui « hors saison » ne vaut plus.
        $this->leaderboards->rebuild();
    }

    /** Joueurs que la clôture classera : les mêmes que le classement du jeu (ni équipe, ni suspendus). */
    public function rankedCount(): int
    {
        return $this->ranked()->count();
    }

    /**
     * Active → Terminée. Fige le classement dans season_standings, puis remet tous les niveaux à BASE_ELO.
     * Ne se défait pas : le classement figé est la seule trace des niveaux de la saison.
     *
     * @return int Nombre de joueurs classés
     *
     * @throws DomainException La saison n'est pas active
     */
    public function close(Season $season): int
    {
        $count = DB::transaction(function () use ($season) {
            // Verrou : deux clôtures simultanées ne figent pas deux fois, la seconde trouve la saison terminée.
            if (Season::whereKey($season->id)->lockForUpdate()->value('status') !== 'active') {
                throw new DomainException(__('admin.seasons.not_active'));
            }

            // Même ordre que le classement du jeu : niveau décroissant, puis identifiant.
            $count = DB::table('season_standings')->insertUsing(
                ['season_id', 'player_id', 'rank', 'elo', 'city', 'created_at', 'updated_at'],
                $this->ranked()->selectRaw('?, id, row_number() over (order by elo desc, id), elo, city, now(), now()', [$season->id]),
            );

            // Tous les joueurs repartent du même niveau, y compris ceux qui n'étaient pas classés.
            DB::table('players')->where('elo', '!=', self::BASE_ELO)->update(['elo' => self::BASE_ELO]);

            $season->forceFill(['status' => 'closed'])->save();

            Audit::record('season.closed', $season, null, ['name' => $season->name, 'players' => $count]);

            return $count;
        });

        $this->leaderboards->forgetCities($season->id);
        $this->leaderboards->rebuild();

        return $count;
    }

    private function ranked(): Builder
    {
        return DB::table('players')->where('is_staff', false)->where('status', 'active')->whereNull('deleted_at');
    }
}
