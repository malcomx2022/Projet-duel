<?php

namespace App\Services;

use App\Enums\AdminRole;
use App\Models\Payment;
use App\Models\Question;
use App\Models\Season;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Chiffres du tableau de bord de l'administration. Tout vient de la base : aucun chiffre n'est écrit en dur.
 * Les jours se comptent à l'heure de Cotonou (config duel.timezone), comme dans le jeu.
 */
class Dashboard
{
    /** Les chiffres d'activité balaient les duels et les réponses : gardés cinq minutes. */
    private const TTL = 300;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return array{active_players: int, duels_yesterday: int, retention: ?int, challenges: int, days: list<array{day: string, duels: int}>}
     */
    public function activity(): array
    {
        return Cache::remember('dashboard:activity', self::TTL, function (): array {
            $zone = config('duel.timezone');
            $today = now($zone)->startOfDay();
            $yesterday = $today->copy()->subDay();
            // Les dates sont en UTC dans la base : une borne de jour de Cotonou s'y convertit avant de comparer.
            $utc = fn (CarbonInterface $moment): CarbonInterface => $moment->copy()->utc();

            // Duels par jour sur les quatorze derniers jours complets. Le défi du jour n'est pas un duel.
            $perDay = DB::table('duels')
                ->where('state', 'finished')->whereNotIn('mode', ['daily', 'tournament'])->whereNull('deleted_at')
                ->where('finished_at', '>=', $utc($today->copy()->subDays(14)))
                ->where('finished_at', '<', $utc($today))
                ->selectRaw("to_char((finished_at at time zone 'UTC') at time zone ?, 'YYYY-MM-DD') as day, count(*) as duels", [$zone])
                ->groupBy('day')
                ->pluck('duels', 'day');

            $days = [];
            for ($ago = 14; $ago >= 1; $ago--) {
                $day = $today->copy()->subDays($ago)->toDateString();
                $days[] = ['day' => $day, 'duels' => (int) ($perDay[$day] ?? 0)];
            }

            // Retour à J+7 : parmi les joueurs inscrits il y a sept jours (comptés depuis hier, dernier jour complet),
            // la part de ceux qui ont joué hier. Nul si personne ne s'est inscrit ce jour-là.
            $cohort = DB::table('players')
                ->where('is_staff', false)
                ->where('created_at', '>=', $utc($yesterday->copy()->subDays(7)))
                ->where('created_at', '<', $utc($yesterday->copy()->subDays(6)))
                ->pluck('id');

            $returned = $cohort->isEmpty() ? 0 : DB::table('duel_answers')
                ->whereIn('player_id', $cohort)
                ->where('served_at', '>=', $utc($yesterday))
                ->where('served_at', '<', $utc($today))
                ->distinct()
                ->count('player_id');

            return [
                // Sans les comptes de l'équipe, qui enregistrent des parties avant le lancement.
                'active_players' => DB::table('duel_answers')->where('served_at', '>=', now()->subDays(7))
                    ->whereNotIn('player_id', DB::table('players')->select('id')->where('is_staff', true))->distinct()->count('player_id'),
                'duels_yesterday' => end($days)['duels'],
                'retention' => $cohort->isEmpty() ? null : (int) round(100 * $returned / $cohort->count()),
                'challenges' => DB::table('duels')->where('mode', 'challenge')->where('created_at', '>=', now()->subDays(7))->whereNull('deleted_at')->count(),
                'days' => $days,
            ];
        });
    }

    /**
     * Ce qui attend une décision, pour les seuls modules que le rôle peut ouvrir. Non mis en cache :
     * un compteur doit baisser dès que le membre a traité la ligne.
     *
     * @return array<string, int> Nombre par module (questions, reports, duels, rewards, sponsors, api_keys, webhooks,
     *                            translations, integrations, payments, refunds, seasons, tournaments)
     */
    public function todo(AdminRole $role): array
    {
        $counts = [
            'questions' => fn (): int => DB::table('questions')->where('status', 'pending')->whereNull('deleted_at')->count(),
            // Une ligne par question signalée, comme le module Signalements.
            'reports' => fn (): int => DB::table('question_reports')->where('status', 'open')->distinct()->count('question_id'),
            'duels' => fn (): int => DB::table('duels')->where('state', 'finished')->whereNull('deleted_at')
                ->whereIn('id', DB::table('cheat_flags')->select('duel_id')->where('decision', 'pending'))->count(),
            'rewards' => fn (): int => DB::table('rewards')->where('status', 'to_assign')->count(),
            'sponsors' => fn (): int => DB::table('sponsors')->where('status', 'signed')->count(),
            // Lot 7 : une clé active qui ne sert plus depuis 90 jours est à révoquer ; un webhook désactivé
            // (déclaré par un partenaire, ou coupé après 20 échecs) attend une décision.
            'api_keys' => fn (): int => DB::table('api_keys')->whereNull('revoked_at')
                ->whereRaw('coalesce(last_used_at, created_at) < ?', [now()->subDays(90)])->count(),
            // Ni ceux coupés à la main, ni ceux d'une clé révoquée : il n'y a plus rien à décider.
            'webhooks' => fn (): int => DB::table('webhooks')->where('enabled', false)
                ->where(fn ($query) => $query->whereNull('disabled_reason')->orWhere('disabled_reason', 'failures'))->count(),
            // Revue des écrans du 8 décembre : les trois compteurs de la démo que le lot 3 avait reportés faute de module.
            // Questions publiées ou à valider sans anglais : les mêmes que le module Traductions.
            // Revue fonctionnelle du 12 décembre : rien à traduire tant que l'anglais n'est pas ouvert aux joueurs.
            'translations' => fn (): int => in_array('en', $this->settings->get('locales', config('duel.locales')), true)
                ? Question::whereIn('status', ['pending', 'published'])->whereDoesntHave('en')->count() : 0,
            'integrations' => fn (): int => collect(app(Integrations::class)->rows())->where('state', 'error')->count(),
            'payments' => fn (): int => DB::table('payments')->where('status', Payment::PENDING)->count(),
            // Encaissé sans rien livrer (second paiement d'un même parcours) : le joueur attend son argent.
            'refunds' => fn (): int => Payment::undelivered()->count(),
            // Revue fonctionnelle du 12 décembre. La clôture d'une saison reste manuelle : finie, elle crédite encore ses villes.
            'seasons' => fn (): int => DB::table('seasons')->where('status', 'active')
                ->whereDate('ends_on', '<', now(config('duel.timezone'))->toDateString())->count(),
            // Un tournoi que la tâche de la minute n'a pu ouvrir ou clore (banque insuffisante, alerte en attente, lot lié).
            'tournaments' => fn (): int => DB::table('tournaments')
                ->where(fn ($query) => $query->where('status', 'scheduled')->where('starts_at', '<', now()->subMinutes(5)))
                ->orWhere(fn ($query) => $query->where('status', 'live')->where('ends_at', '<', now()->subMinutes(5)))->count(),
        ];

        return collect($counts)
            ->filter(fn (callable $count, string $module): bool => $role->allows($module === 'refunds' ? 'payments' : $module))
            ->map(fn (callable $count): int => $count())
            ->all();
    }

    /**
     * Revenus de la saison en cours, en FCFA : les sponsors au statut Payé, et les paiements des joueurs réussis
     * et livrés (donc ni remboursés, ni à rembourser) pendant la saison, comptée en jours de Cotonou, séparés comme la démo en parcours vendus
     * et achats dans le jeu ; plus les commerçants actifs, et le total des quatre.
     *
     * @return array{season: ?string, sponsors: int, trails: int, game: int, merchants: int, total: int}
     */
    public function revenue(): array
    {
        $season = Season::current();
        $merchants = $this->merchants();
        if ($season === null) {
            return ['season' => null, 'sponsors' => 0, 'trails' => 0, 'game' => 0, 'merchants' => $merchants, 'total' => $merchants];
        }

        $zone = config('duel.timezone');
        $paid = DB::table('payments')->where('status', 'succeeded')->whereNotNull('delivered_at')->where('currency', 'XOF')
            ->where('paid_at', '>=', Carbon::parse($season->starts_on->toDateString(), $zone)->utc())
            ->where('paid_at', '<', Carbon::parse($season->ends_on->toDateString(), $zone)->addDay()->utc())
            ->selectRaw("COALESCE(SUM(amount) FILTER (WHERE product LIKE 'trail:%'), 0) AS trails, COALESCE(SUM(amount) FILTER (WHERE product NOT LIKE 'trail:%'), 0) AS game")
            ->first();
        $revenue = [
            'season' => $season->name,
            'sponsors' => (int) DB::table('sponsors')->where('season_id', $season->id)->where('status', 'paid')->sum('amount'),
            'trails' => (int) $paid->trails,
            'game' => (int) $paid->game,
            'merchants' => $merchants,
        ];

        return $revenue + ['total' => $revenue['sponsors'] + $revenue['trails'] + $revenue['game'] + $merchants];
    }

    /** Commerçants actifs (lot 8) : la somme de leurs formules, réglées hors du jeu. Comme la démo, sans borne de saison. */
    private function merchants(): int
    {
        return (int) DB::table('merchants')->where('status', 'active')->where('currency', 'XOF')->sum('price');
    }
}
