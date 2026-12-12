<?php

namespace App\Services;

use App\Exceptions\CouponRefused;
use App\Exceptions\DuelInProgress;
use App\Exceptions\FeatureDisabled;
use App\Models\Duel;
use App\Models\Player;
use App\Models\Reward;
use App\Models\Tournament;
use App\Models\TournamentEntry;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Tournois (lot 8) : une épreuve commune. À l'heure dite, pendant une fenêtre, chaque inscrit joue une fois
 * la même série de questions, aux règles du duel. Le classement final désigne le gagnant du lot.
 *
 * Règle 2 du projet : l'inscription est gratuite et n'est liée à aucun achat ; rien ne se tire au sort.
 * À score égal, le temps total de réponse départage, puis l'heure d'inscription.
 * La partie se joue par le moteur du duel, seul, comme le défi du jour ; elle ne rapporte ni niveau,
 * ni carte, ni points de ville.
 */
class Tournaments
{
    public function __construct(private Settings $settings, private QuestionDraw $draw, private DuelEngine $engine) {}

    /**
     * Ce que le jeu montre : les tournois programmés ou en cours de l'édition, puis le dernier terminé.
     * Rien de personnel sur les autres joueurs, hors le classement final (pseudo, ville, score), comme les ligues.
     *
     * @return list<array<string, mixed>>
     */
    public function catalogue(Player $player): array
    {
        $query = fn () => Tournament::where('country', config('duel.country'))->with('sponsor')->withCount('entries');
        $list = $query()->whereIn('status', ['scheduled', 'live'])->orderBy('starts_at')->orderBy('id')->get();
        if ($last = $query()->where('status', 'finished')->orderByDesc('finished_at')->orderByDesc('id')->first()) {
            $list->push($last);
        }

        $ids = $list->pluck('id');
        $entries = TournamentEntry::where('player_id', $player->id)->whereIn('tournament_id', $ids)->get()->keyBy('tournament_id');
        $duels = Duel::whereIn('id', $entries->pluck('duel_id')->filter())->get()->keyBy('id');
        // Aucun tournoi doté avant l'avis juridique (décision du 30 novembre) : sans l'interrupteur, aucun lot ne s'affiche.
        $prizes = $this->endowedAllowed() ? Reward::whereIn('tournament_id', $ids)->orderBy('id')->get()->groupBy('tournament_id') : collect();

        return $list->map(function (Tournament $tournament) use ($entries, $duels, $prizes): array {
            $entry = $entries->get($tournament->id);
            $duel = $entry?->duel_id ? $duels->get($entry->duel_id) : null;

            return [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'starts_at' => $tournament->starts_at->utc()->toIso8601ZuluString(),
                'ends_at' => $tournament->ends_at->utc()->toIso8601ZuluString(),
                'state' => $tournament->status,
                // Le logo du sponsor arrive avec l'emplacement sponsor (groupe G du lot 8).
                'sponsor' => $tournament->sponsor ? ['name' => $tournament->sponsor->name, 'logo_url' => null] : null,
                'prize' => $prizes->get($tournament->id)?->first()->label,
                'entries_count' => $tournament->entries_count,
                // Série tirée : son nombre ; avant l'ouverture : le réglage du duel, qui servira au tirage.
                'questions_count' => count($tournament->question_ids ?? []) ?: $this->settings->int('duel.questions'),
                'me' => [
                    'registered' => $entry !== null,
                    'played' => $duel !== null,
                    // Le score est celui de la partie finie ; le rang n'existe qu'une fois le tournoi clos.
                    'score' => $duel?->state === 'finished' ? (int) $duel->score_a : null,
                    'rank' => $entry?->rank,
                ],
                'top' => $tournament->status === 'finished' ? $this->top($tournament, 10) : [],
            ];
        })->all();
    }

    /**
     * Les premiers du classement figé d'un tournoi clos.
     *
     * @return list<array{rank: int, nickname: string, city: string, score: int}>
     */
    public function top(Tournament $tournament, int $size): array
    {
        return DB::table('tournament_entries as e')
            ->join('players as p', 'p.id', '=', 'e.player_id')
            ->where('e.tournament_id', $tournament->id)->whereNotNull('e.rank')
            // Les mêmes filtres qu'à la clôture : un joueur suspendu ou supprimé depuis ne s'affiche plus au podium.
            ->where('p.is_staff', false)->where('p.status', 'active')->whereNull('p.deleted_at')
            ->orderBy('e.rank')->limit($size)
            ->get(['e.rank', 'p.nickname', 'p.city', 'e.score'])
            ->map(fn ($row) => ['rank' => (int) $row->rank, 'nickname' => $row->nickname, 'city' => $row->city, 'score' => (int) $row->score])
            ->all();
    }

    /**
     * Inscription, ouverte jusqu'à l'heure de fin. Rejouer la demande rend la même inscription.
     *
     * @return array{0: TournamentEntry, 1: bool} l'inscription, et si elle vient d'être créée
     *
     * @throws CouponRefused Téléphone non vérifié (403, phone_unverified)
     * @throws ConflictHttpException Le tournoi est terminé
     */
    public function register(Player $player, Tournament $tournament): array
    {
        $this->requireVerifiedPhone($player);

        $key = ['tournament_id' => $tournament->id, 'player_id' => $player->id];

        if ($existing = TournamentEntry::where($key)->first()) {
            return [$existing, false];
        }

        if ($tournament->status === 'finished' || now()->gte($tournament->ends_at)) {
            throw new ConflictHttpException;
        }

        try {
            return [TournamentEntry::create($key), true];
        } catch (UniqueConstraintViolationException) {
            return [TournamentEntry::where($key)->firstOrFail(), false]; // deux demandes au même instant
        }
    }

    /**
     * Programmé → En cours : la série est tirée maintenant, pas avant, d'une graine que personne ne connaît.
     *
     * @throws DomainException Le tournoi n'est plus programmé, ou la banque ne suffit pas à tirer la série
     */
    public function open(Tournament $tournament): void
    {
        DB::transaction(function () use ($tournament) {
            if (Tournament::whereKey($tournament->id)->lockForUpdate()->value('status') !== 'scheduled') {
                throw new DomainException(__('admin.tournaments.not_scheduled'));
            }
            if (! $this->endowedAllowed() && Reward::where('tournament_id', $tournament->id)->exists()) {
                throw new DomainException(__('admin.tournaments.endowed_refused'));
            }

            $tournament->forceFill(['question_ids' => $this->drawFor($tournament), 'status' => 'live'])->save();
        });
    }

    /**
     * La partie du joueur : une seule, pendant la fenêtre, pour un inscrit. Les questions sont celles de tous,
     * dans un ordre propre à chaque joueur ; l'ordre des réponses aussi (graine du duel).
     *
     * @throws FeatureDisabled Les tournois sont coupés dans les réglages
     * @throws CouponRefused Téléphone non vérifié, même pour un inscrit d'avant la règle (403, phone_unverified)
     * @throws DuelInProgress La partie est commencée, pas finie : la PWA la reprend
     * @throws ConflictHttpException Tournoi pas en cours, joueur non inscrit, ou partie déjà jouée
     */
    public function start(Player $player, int $tournamentId): Duel
    {
        if (! ($this->settings->get('features', [])['tournaments'] ?? false)) {
            throw new FeatureDisabled('tournaments');
        }
        $this->requireVerifiedPhone($player);

        $duel = DB::transaction(function () use ($player, $tournamentId) {
            // Verrou partagé : close() prend la même ligne en exclusif, et attend donc cette partie avant de
            // chercher les parties en cours. Aucune partie ne naît dans un tournoi en train de se clore.
            $tournament = Tournament::where('country', config('duel.country'))->sharedLock()->find($tournamentId);
            $entry = $tournament
                ? TournamentEntry::where('tournament_id', $tournament->id)->where('player_id', $player->id)->lockForUpdate()->first()
                : null;

            if ($entry === null || $tournament->status !== 'live' || now()->gte($tournament->ends_at)) {
                throw new ConflictHttpException;
            }

            // Refus rendu, pas levé : levé ici, il annulerait la clôture que refresh vient de faire.
            if ($entry->duel_id !== null) {
                return $this->engine->refresh(Duel::findOrFail($entry->duel_id))->state === 'playing'
                    ? new DuelInProgress($entry->duel_id)
                    : new ConflictHttpException;
            }

            $seed = random_int(1, PHP_INT_MAX);
            $duel = new Duel(['mode' => 'tournament', 'state' => 'playing', 'player_a_id' => $player->id, 'seed' => $seed, 'season_id' => $tournament->season_id]);
            $duel->tournament_id = $tournament->id;

            try {
                $duel->save();
            } catch (UniqueConstraintViolationException) {
                throw new ConflictHttpException; // la base garde la première partie
            }

            $order = (new Randomizer(new Xoshiro256StarStar($seed)))->shuffleArray($tournament->question_ids);
            foreach ($order as $index => $questionId) {
                $duel->questions()->attach($questionId, ['position' => $index + 1]);
            }

            $entry->forceFill(['duel_id' => $duel->id])->save();

            return $duel;
        });

        return $duel instanceof ConflictHttpException ? throw $duel : $duel;
    }

    /**
     * En cours → Terminé : fige le classement. Ne se défait pas : c'est lui qui attribue le lot.
     * Une alerte anti-triche en attente bloque la clôture, comme pour une saison : annuler une partie
     * après coup ne corrigerait plus le classement figé.
     *
     * @return int Nombre de joueurs classés
     *
     * @throws DomainException Le tournoi n'est pas en cours, des parties le sont encore, ou des alertes attendent
     */
    public function close(Tournament $tournament): int
    {
        // Les parties abandonnées se constatent ici : rien d'autre ne le fait pour un joueur parti. Hors de la
        // transaction de clôture, chacune dans la sienne : un refus plus bas (alerte levée par cette clôture
        // même, partie encore en cours) n'annule ni la partie close, ni l'alerte, ni sa trace.
        Duel::where('tournament_id', $tournament->id)->where('state', 'playing')->get()->each(fn (Duel $duel) => $this->engine->refresh($duel));

        return DB::transaction(function () use ($tournament) {
            if (Tournament::whereKey($tournament->id)->lockForUpdate()->value('status') !== 'live') {
                throw new DomainException(__('admin.tournaments.not_live'));
            }

            $duels = Duel::where('tournament_id', $tournament->id);

            if ((clone $duels)->where('state', 'playing')->exists()) {
                throw new DomainException(__('admin.tournaments.games_in_progress'));
            }

            $suspects = DB::table('cheat_flags')->where('decision', 'pending')->whereIn('duel_id', (clone $duels)->select('id'))->count();
            if ($suspects > 0) {
                throw new DomainException(trans_choice('admin.tournaments.suspects_pending', $suspects, ['count' => $suspects]));
            }

            // Score, puis temps total de réponse, puis heure d'inscription. Jamais de hasard.
            // Ni les comptes de l'équipe, ni les joueurs suspendus, ni les parties annulées ne sont classés.
            $ranked = DB::table('tournament_entries as e')
                ->join('duels as d', 'd.id', '=', 'e.duel_id')
                ->join('players as p', 'p.id', '=', 'e.player_id')
                ->where('e.tournament_id', $tournament->id)
                ->where('d.state', 'finished')->whereNull('d.deleted_at')
                ->where('p.is_staff', false)->where('p.status', 'active')->whereNull('p.deleted_at')
                ->selectRaw('e.id, d.score_a as score, (select coalesce(sum(a.elapsed_ms), 0) from duel_answers a where a.duel_id = d.id) as elapsed_ms')
                ->orderByDesc('score')->orderBy('elapsed_ms')->orderBy('e.created_at')->orderBy('e.id')
                ->get();

            foreach ($ranked as $index => $row) {
                DB::table('tournament_entries')->where('id', $row->id)
                    ->update(['score' => $row->score, 'elapsed_ms' => $row->elapsed_ms, 'rank' => $index + 1]);
            }

            $tournament->forceFill(['status' => 'finished', 'finished_at' => now()])->saveQuietly();
            Audit::record('tournament.closed', $tournament, null, ['name' => $tournament->name, 'players' => $ranked->count()]);

            return $ranked->count();
        });
    }

    /**
     * Ouvre et clôt à l'heure dite. Appelé chaque minute par « tournaments:tick ». Un tournoi qui ne peut pas
     * s'ouvrir ou se clore (banque insuffisante, partie en cours, alerte en attente) est repris à la minute suivante.
     *
     * @return list<string> Ce qui a été fait ou refusé, pour la sortie de la commande
     */
    public function tick(): array
    {
        // Coupés dans les réglages, les tournois restent en l'état : rien ne s'ouvre ni ne se clôt, tout reprend à la réouverture.
        if (! ($this->settings->get('features', [])['tournaments'] ?? false)) {
            return [];
        }

        $done = [];

        foreach (Tournament::where('status', 'scheduled')->where('starts_at', '<=', now())->orderBy('id')->get() as $tournament) {
            $done[] = $this->attempt($tournament, 'opened', fn () => $this->open($tournament));
        }

        foreach (Tournament::where('status', 'live')->where('ends_at', '<=', now())->orderBy('id')->get() as $tournament) {
            $done[] = $this->attempt($tournament, 'closed', fn () => $this->close($tournament));
        }

        return $done;
    }

    /**
     * Un compte invité ne coûte rien : sans numéro vérifié, il jouerait l'épreuve en éclaireur avant son vrai compte.
     * Même refus que pour un coupon (ApiExceptionRenderer) : 403 forbidden, details.reason « phone_unverified ».
     */
    private function requireVerifiedPhone(Player $player): void
    {
        if ($player->phone === null || $player->phone_verified_at === null) {
            throw new CouponRefused(403, 'phone_unverified');
        }
    }

    private function attempt(Tournament $tournament, string $step, callable $do): string
    {
        try {
            $do();

            return __("admin.tournaments.tick_{$step}", ['name' => $tournament->name]);
        } catch (DomainException $refusal) {
            $message = __('admin.tournaments.tick_refused', ['name' => $tournament->name, 'reason' => $refusal->getMessage()]);
            // La sortie de la commande se perd dans le planificateur : niveau erreur, pour que l'équipe le sache.
            Log::error("Tournoi {$message}");

            return $message;
        }
    }

    /** Interrupteur de Réglages, à n'ouvrir qu'après l'avis juridique sur les lots. */
    public function endowedAllowed(): bool
    {
        return (bool) ($this->settings->get('features', [])['endowed_tournaments'] ?? false);
    }

    /**
     * Questions traduites dans toutes les langues actives, pour que tous aient les mêmes ; à défaut en français
     * seulement, comme le défi du jour.
     *
     * @return list<int>
     *
     * @throws DomainException La banque ne suffit pas
     */
    private function drawFor(Tournament $tournament): array
    {
        $seed = random_int(1, PHP_INT_MAX);
        $event = $tournament->season?->event;

        try {
            return $this->draw->draw($seed, $this->settings->get('locales', config('duel.locales')), $event);
        } catch (ServiceUnavailableHttpException) {
            try {
                return $this->draw->draw($seed, ['fr'], $event);
            } catch (ServiceUnavailableHttpException) {
                throw new DomainException(__('admin.tournaments.no_questions'));
            }
        }
    }
}
