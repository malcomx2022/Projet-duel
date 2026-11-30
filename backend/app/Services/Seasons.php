<?php

namespace App\Services;

use App\Models\Season;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Vie d'une saison dans l'administration : Brouillon → Programmée → Active → Terminée.
 * Qui a le droit de faire quoi est dans SeasonPolicy ; ici, ce que chaque étape écrit. Chaque étape relit
 * le statut sous verrou : le bouton a pu être affiché avant qu'un autre membre n'agisse.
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

    /**
     * Brouillon → Programmée : la saison s'annonce dans le jeu (Season::current).
     *
     * @throws DomainException La saison n'est plus un brouillon
     */
    public function schedule(Season $season): void
    {
        DB::transaction(function () use ($season) {
            $this->expect($season, 'draft');
            $season->forceFill(['status' => 'scheduled'])->save();
        });
    }

    /**
     * Programmée → Active : les duels créditent désormais ses villes.
     *
     * @throws DomainException La saison n'est plus programmée, ou une autre saison est déjà active
     */
    public function activate(Season $season): void
    {
        try {
            DB::transaction(function () use ($season) {
                $this->expect($season, 'scheduled');

                if (Season::where('status', 'active')->where('country', $season->country)->whereKeyNot($season->id)->exists()) {
                    throw new DomainException(__('admin.seasons.already_active'));
                }

                $season->forceFill(['status' => 'active'])->save();
            });
        } catch (UniqueConstraintViolationException) {
            // Deux activations au même instant : l'index unique de la base a tranché.
            throw new DomainException(__('admin.seasons.already_active'));
        }

        // Le classement des villes est rangé par saison active : celui « hors saison » ne vaut plus.
        $this->leaderboards->rebuild();
    }

    /** Joueurs que la clôture classera : les mêmes que le classement du jeu (ni équipe, ni suspendus). */
    public function rankedCount(): int
    {
        return $this->ranked()->count();
    }

    /** Duels finis dont une alerte anti-triche attend encore une décision. */
    public function pendingSuspects(): int
    {
        return DB::table('duels')
            ->where('state', 'finished')
            ->whereNull('deleted_at')
            ->whereIn('id', DB::table('cheat_flags')->select('duel_id')->where('decision', 'pending'))
            ->count();
    }

    /**
     * Active → Terminée. Fige le classement dans season_standings, puis remet tous les niveaux à BASE_ELO.
     * Ne se défait pas : le classement figé est la seule trace des niveaux de la saison, et c'est lui qui
     * attribue les lots. Les duels suspects se traitent donc avant : annuler un duel après la clôture
     * ne corrigerait plus le classement figé.
     *
     * @return int Nombre de joueurs classés
     *
     * @throws DomainException La saison n'est pas active, ou des duels suspects attendent une décision
     */
    public function close(Season $season): int
    {
        $count = DB::transaction(function () use ($season) {
            $this->expect($season, 'active');

            if (($suspects = $this->pendingSuspects()) > 0) {
                throw new DomainException(trans_choice('admin.seasons.suspects_pending', $suspects, ['count' => $suspects]));
            }

            // Même ordre que le classement du jeu : niveau décroissant, puis identifiant.
            $count = DB::table('season_standings')->insertUsing(
                ['season_id', 'player_id', 'rank', 'elo', 'city', 'created_at', 'updated_at'],
                $this->ranked()->selectRaw('?, id, row_number() over (order by elo desc, id), elo, city, now(), now()', [$season->id]),
            );

            // Tous les joueurs repartent du même niveau, y compris ceux qui n'étaient pas classés.
            DB::table('players')->where('elo', '!=', self::BASE_ELO)->update(['elo' => self::BASE_ELO]);

            $season->forceFill(['status' => 'closed', 'closed_at' => now()])->save();

            // Le bilan de chaque sponsor de la saison se fige avec elle (les lots, eux, s'attribuent après).
            app(SponsorReports::class)->freeze($season);

            Audit::record('season.closed', $season, null, ['name' => $season->name, 'players' => $count]);
            app(Webhooks::class)->dispatch('season.closed', [
                'id' => $season->id, 'name' => $season->name,
                'starts_on' => $season->starts_on->toDateString(), 'ends_on' => $season->ends_on->toDateString(),
            ]);

            return $count;
        });

        $this->leaderboards->forgetCities($season->id);
        $this->leaderboards->rebuild();

        return $count;
    }

    /** @throws DomainException Le statut en base n'est pas celui que l'étape attend */
    private function expect(Season $season, string $status): void
    {
        if (Season::whereKey($season->id)->lockForUpdate()->value('status') !== $status) {
            throw new DomainException(__('admin.seasons.stale'));
        }
    }

    private function ranked(): Builder
    {
        return DB::table('players')->where('is_staff', false)->where('status', 'active')->whereNull('deleted_at');
    }
}
