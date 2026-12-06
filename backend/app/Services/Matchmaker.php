<?php

namespace App\Services;

use App\Events\OpponentFound;
use App\Exceptions\DuelInProgress;
use App\Models\Duel;
use App\Models\Player;
use App\Models\Season;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Trouve un adversaire au joueur.
 *
 *  1. Un autre joueur attend, de niveau proche : duel direct.
 *  2. Sinon le duel attend duel.search_seconds. Passé ce délai, il devient différé : le joueur affronte
 *     la partie enregistrée d'un autre joueur, sur les mêmes questions.
 *  3. Aucune partie enregistrée (base vide) : il joue seul, sans résultat, et sa partie servira au suivant.
 *
 * Jamais d'adversaire simulé. Les questions ne sont tirées qu'au début du jeu, quand les langues des deux
 * joueurs sont connues. La bascule en différé se fait à la lecture du duel (resolve) : aucune tâche de fond.
 */
class Matchmaker
{
    // Clé arbitraire du verrou consultatif PostgreSQL qui met en file les créations de duel.
    private const LOCK = 20261228;

    public function __construct(private Settings $settings, private QuestionDraw $draw, private DuelEngine $engine) {}

    /**
     * @param  string|null  $challenge  Défi par lien : « {duel}-{a|b} », la partie d'un joueur dans un duel terminé
     *
     * @throws DuelInProgress Le joueur a déjà un duel en cours
     * @throws TooManyRequestsHttpException Limite de duels par heure atteinte
     */
    public function start(Player $player, ?string $challenge = null): Duel
    {
        return DB::transaction(function () use ($player, $challenge) {
            // Les contrôles du joueur passent sous un verrou à lui : deux demandes du même joueur se suivent.
            DB::select('select pg_advisory_xact_lock(?, hashtext(?))', [self::LOCK, $player->id]);

            $this->guardInProgress($player);
            $this->guardHourlyLimit($player);

            if ($challenge !== null) {
                return $this->challenge($player, $challenge);
            }

            // Test de charge du lot 4 : les créations de duel faisaient la queue derrière ce verrou, tenu jusqu'à
            // l'écriture du COMMIT sur disque (plus de 20 s d'attente à 200 joueurs). Ne pas attendre cette
            // écriture rend le verrou aussitôt. Une panne de PostgreSQL peut perdre la dernière fraction de
            // seconde de créations : le joueur relance sa recherche. Le réglage vaut pour toute la transaction,
            // donc aussi pour la clôture du duel précédent faite plus haut par guardInProgress : perdue de même,
            // elle est refaite par DuelEngine::settle au prochain appel sur ce duel.
            DB::statement('set local synchronous_commit = off');

            // ponytail: un seul verrou pour l'appariement, sinon deux joueurs arrivés à la même milliseconde ne se
            // verraient pas. Une tranche de niveau n'aiderait pas au lancement : tous les joueurs partent au même niveau.
            DB::select('select pg_advisory_xact_lock(?)', [self::LOCK]);

            return $this->joinWaiting($player) ?? Duel::create([
                'mode' => 'live', 'state' => 'searching', 'player_a_id' => $player->id, 'seed' => random_int(1, PHP_INT_MAX),
            ]);
        });
    }

    /** Un duel en recherche depuis plus de duel.search_seconds devient différé. Sans effet sur les autres. */
    public function resolve(Duel $duel): Duel
    {
        return DB::transaction(function () use ($duel) {
            $duel = Duel::whereKey($duel->id)->lockForUpdate()->firstOrFail();

            if ($duel->state !== 'searching' || ! $this->searchExpired($duel)) {
                return $duel;
            }

            $player = $duel->playerA;
            $recording = $this->findRecording($player);
            $duel->mode = 'async';

            if ($recording === null) {
                $this->begin($duel, [$player->locale]);
            } else {
                $duel->player_b_id = $recording->player_id;
                $duel->source_duel_id = $recording->duel_id;
                $this->begin($duel, questionIds: $this->questionIds($recording->duel_id));
            }

            return $duel;
        });
    }

    /** Un seul duel en cours par joueur. Une recherche restée sans suite est annulée au passage. */
    private function guardInProgress(Player $player): void
    {
        $current = Duel::query()
            ->whereIn('state', ['searching', 'playing'])
            ->whereNotIn('mode', ['daily', 'tournament'])
            ->where(fn ($query) => $query
                ->where('player_a_id', $player->id)
                ->orWhere(fn ($query) => $query->where('mode', 'live')->where('player_b_id', $player->id)))
            ->get();

        foreach ($current as $duel) {
            if ($duel->state === 'searching' && $this->searchExpired($duel)) {
                // Le joueur a quitté pendant la recherche : on ne lui lance pas un duel dans le dos.
                // Seulement s'il cherche encore : un adversaire (ou resolve) a pu l'engager depuis la lecture.
                if (Duel::whereKey($duel->id)->where('state', 'searching')->update(['state' => 'cancelled']) > 0) {
                    continue;
                }

                throw new DuelInProgress($duel->id);
            }

            // Un duel « en cours » peut être fini sans que personne ne l'ait constaté (abandon, échéances).
            if ($duel->state === 'searching' || $this->engine->refresh($duel)->state === 'playing') {
                throw new DuelInProgress($duel->id);
            }
        }
    }

    /** duel.per_hour duels par heure, pour le joueur et pour tous les comptes du même appareil. */
    private function guardHourlyLimit(Player $player): void
    {
        $ids = $player->device_hash
            ? Player::where('device_hash', $player->device_hash)->pluck('id')->push($player->id)->unique()->all()
            : [$player->id];

        $played = Duel::query()
            ->where('created_at', '>', now()->subHour())
            ->where('state', '!=', 'cancelled')
            ->whereNotIn('mode', ['daily', 'tournament'])
            ->where(fn ($query) => $query
                ->whereIn('player_a_id', $ids)
                ->orWhere(fn ($query) => $query->where('mode', 'live')->whereIn('player_b_id', $ids)))
            ->count();

        if ($played >= $this->settings->int('duel.per_hour')) {
            throw new TooManyRequestsHttpException;
        }
    }

    /** Rejoint le plus ancien joueur en attente, de niveau proche et d'un autre appareil. */
    private function joinWaiting(Player $player): ?Duel
    {
        $window = $this->settings->int('duel.elo_window');

        $duel = Duel::query()
            ->select('duels.*')
            ->join('players', 'players.id', '=', 'duels.player_a_id')
            ->where('duels.state', 'searching')
            ->where('duels.mode', 'live')
            ->where('duels.created_at', '>', now()->subSeconds($this->settings->int('duel.search_seconds')))
            ->where('duels.player_a_id', '!=', $player->id)
            ->where('players.status', 'active')
            ->whereBetween('players.elo', [$player->elo - $window, $player->elo + $window])
            // Deux comptes du même appareil ne s'affrontent pas : ce serait jouer contre soi-même.
            ->when($player->device_hash, fn ($query, $hash) => $query->where(fn ($query) => $query
                ->whereNull('players.device_hash')
                ->orWhere('players.device_hash', '!=', $hash)))
            ->orderBy('duels.created_at')
            ->lock('for update of duels')
            ->first();

        if ($duel === null) {
            return null;
        }

        $duel->player_b_id = $player->id;
        $this->begin($duel, [$duel->playerA->locale, $player->locale]);

        // Prévient le joueur qui attendait, une fois la transaction validée. Sans WebSocket, il le verra
        // à sa prochaine lecture du duel : l'échec de la diffusion ne fait pas échouer la requête.
        DB::afterCommit(fn () => rescue(fn () => event(new OpponentFound($duel->id))));

        return $duel;
    }

    private function challenge(Player $player, string $challenge): Duel
    {
        // Les identifiants sont en minuscules ; un lien recopié en majuscules désigne le même défi.
        $challenge = strtolower($challenge);
        [$sourceId, $side] = [substr($challenge, 0, 26), substr($challenge, -1)];

        $source = Duel::whereKey($sourceId)->where('state', 'finished')->whereNotIn('mode', ['daily', 'tournament'])->first();
        $recordedId = match (true) {
            $source === null => null,
            $side === 'a' => $source->player_a_id,
            default => $source->mode === 'live' ? $source->player_b_id : null,
        };

        if ($recordedId === null) {
            throw new NotFoundHttpException;
        }

        if ($recordedId === $player->id) {
            throw ValidationException::withMessages(['challenge' => __('errors.challenge_self')]);
        }

        // Déjà vu ces questions (il était dans ce duel, ou a déjà relevé ce défi), ou questions retirées depuis.
        if (in_array($player->id, [$source->player_a_id, $source->player_b_id], true)
            || $this->alreadyFaced($player)->where('faced.source_duel_id', $source->id)->exists()
            || $this->unplayable($player->locale)->where('sq.duel_id', $source->id)->exists()) {
            throw new ConflictHttpException;
        }

        $duel = new Duel([
            // Mode à part : un défi par lien ne rapporte ni niveau, ni carte, ni points de ville (voir DuelEngine).
            'mode' => 'challenge', 'state' => 'searching', 'player_a_id' => $player->id, 'player_b_id' => $recordedId,
            'source_duel_id' => $source->id, 'seed' => $source->seed,
        ]);
        $this->begin($duel, questionIds: $this->questionIds($source->id));

        app(Analytics::class)->track('challenge_accepted', $player->id);

        return $duel;
    }

    /**
     * Le duel commence : questions attachées, saison active notée, état « en cours ».
     *
     * @param  list<string>  $locales  Langues des joueurs présents, pour un nouveau tirage
     * @param  list<int>|null  $questionIds  Questions d'une partie enregistrée, à rejouer telles quelles
     */
    private function begin(Duel $duel, array $locales = [], ?array $questionIds = null): void
    {
        $season = Season::active();
        $questionIds ??= $this->draw->draw($duel->seed, $locales, $season?->event);

        $duel->state = 'playing';
        $duel->season_id = $season?->id;
        $duel->save();

        // Une seule insertion pour toutes les questions : moins de temps sous le verrou d'appariement.
        $duel->questions()->attach(collect(array_values($questionIds))->mapWithKeys(fn ($id, $index) => [$id => ['position' => $index + 1]])->all());
    }

    /**
     * La partie enregistrée à affronter : celle d'un autre joueur actif, d'un autre appareil, au niveau le plus
     * proche. On préfère une partie dont le joueur n'a vu aucune question ; à défaut, une qu'il n'a pas jouée.
     *
     * @return object{duel_id: string, player_id: string}|null
     */
    private function findRecording(Player $player): ?object
    {
        // Chaque duel terminé offre la partie du joueur A, et celle du joueur B s'il était présent (duel direct).
        $sides = DB::table('duels')
            ->select('id as duel_id', 'player_a_id as player_id', 'finished_at')
            ->where('state', 'finished')->whereIn('mode', ['live', 'async', 'challenge'])->whereNull('deleted_at')
            ->unionAll(DB::table('duels')
                ->select('id as duel_id', 'player_b_id as player_id', 'finished_at')
                ->where('state', 'finished')->where('mode', 'live')->whereNull('deleted_at'));

        $candidates = fn (): Builder => DB::query()
            ->fromSub($sides, 's')
            ->join('players as p', 'p.id', '=', 's.player_id')
            ->select('s.duel_id', 's.player_id')
            ->where('p.id', '!=', $player->id)
            ->where('p.status', 'active')
            ->whereNull('p.deleted_at')
            ->when($player->device_hash, fn ($query, $hash) => $query->where(fn ($query) => $query
                ->whereNull('p.device_hash')
                ->orWhere('p.device_hash', '!=', $hash)))
            ->whereNotExists(fn ($query) => $query->from('duels as own')
                ->whereColumn('own.id', 's.duel_id')
                ->where(fn ($query) => $query->where('own.player_a_id', $player->id)->orWhere('own.player_b_id', $player->id)))
            ->whereNotExists($this->alreadyFaced($player)->whereColumn('faced.source_duel_id', 's.duel_id'))
            ->whereNotExists($this->unplayable($player->locale)->whereColumn('sq.duel_id', 's.duel_id'))
            ->orderByRaw('abs(p.elo - ?)', [$player->elo])
            ->orderByDesc('s.finished_at');

        $unseen = $candidates()->whereNotExists(fn ($query) => $query->from('duel_questions as sq')
            ->join('duel_questions as mq', 'mq.question_id', '=', 'sq.question_id')
            ->join('duel_answers as ma', fn ($join) => $join->on('ma.duel_id', '=', 'mq.duel_id')->on('ma.position', '=', 'mq.position'))
            ->whereColumn('sq.duel_id', 's.duel_id')
            ->where('ma.player_id', $player->id));

        return $unseen->first() ?? $candidates()->first();
    }

    /** Les duels différés où le joueur a déjà affronté une partie enregistrée. À filtrer sur faced.source_duel_id. */
    private function alreadyFaced(Player $player): Builder
    {
        return DB::table('duels as faced')->where('faced.player_a_id', $player->id)->where('faced.state', '!=', 'cancelled');
    }

    /**
     * Les questions d'une partie qu'on ne peut plus servir : retirées depuis, ou sans traduction dans la langue
     * du joueur. À filtrer sur sq.duel_id. La question décisive de la partie d'origine n'est pas rejouée.
     */
    private function unplayable(string $locale): Builder
    {
        return DB::table('duel_questions as sq')
            ->join('questions as q', 'q.id', '=', 'sq.question_id')
            ->where('sq.decisive', false)
            ->where(fn ($query) => $query
                ->where('q.status', '!=', 'published')
                ->orWhereNotNull('q.deleted_at')
                ->orWhereNotExists(fn ($query) => $query->from('question_translations as t')
                    ->whereColumn('t.question_id', 'q.id')
                    ->where('t.locale', $locale)));
    }

    /** @return list<int> */
    private function questionIds(string $duelId): array
    {
        return DB::table('duel_questions')->where('duel_id', $duelId)->where('decisive', false)->orderBy('position')->pluck('question_id')->all();
    }

    private function searchExpired(Duel $duel): bool
    {
        return $duel->created_at->copy()->addSeconds($this->settings->int('duel.search_seconds'))->lessThanOrEqualTo(now());
    }
}
