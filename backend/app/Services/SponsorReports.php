<?php

namespace App\Services;

use App\Models\ApiKey;
use App\Models\Reward;
use App\Models\Season;
use App\Models\Sponsor;
use App\Models\SponsorReport;
use App\Models\Tournament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bilan d'audience d'un sponsor (lot 8, docs/plans/lot-8.md, constats 23 à 28).
 * Les mesures d'audience et les tournois se figent à la clôture de la saison ; les lots se lisent toujours
 * au moment de l'affichage, car ils s'attribuent après la clôture. Une mesure que rien n'enregistre pour ce
 * sponsor est absente : ni zéro, ni estimation. Rien de personnel : des comptes, des noms de lots et de tournois.
 */
class SponsorReports
{
    /** Les sponsors qui ont un bilan : signés ou payés, jamais les prospects. */
    public const STATUSES = ['signed', 'paid'];

    /**
     * Ce qui se fige : mesures d'audience et tournois du sponsor, pour sa saison (sponsors.season_id), ou pour
     * la saison qui se clôt quand il en est le sponsor principal sans y être rattaché.
     * Le bilan provisoire et le bilan figé passent tous deux par ici.
     *
     * @return array{metrics: array<string, int>, tournaments: list<array{name: string, starts_at: string, entries: int, played: int}>}
     */
    public function measure(Sponsor $sponsor, ?int $seasonId = null): array
    {
        $seasonId ??= $sponsor->season_id;
        $metrics = [];

        // Sans logo, rien n'a jamais été servi : la mesure n'existe pas, elle ne vaut pas zéro.
        $exposures = DB::table('sponsor_exposures')->where('sponsor_id', $sponsor->id);
        if ($sponsor->logo_path !== null || $exposures->exists()) {
            $metrics['players_exposed'] = (clone $exposures)->distinct()->count('player_id');
            $metrics['logo_views'] = $exposures->count();
        }

        if ($seasonId !== null) {
            $duels = DB::table('duels')->where('season_id', $seasonId)->whereNull('deleted_at');

            if ($sponsor->theme !== null) {
                $metrics['themed_duels'] = (clone $duels)->where('state', 'finished')->whereNotIn('mode', ['daily', 'tournament'])
                    ->whereExists(fn ($query) => $query->from('duel_questions')
                        ->join('questions', 'questions.id', '=', 'duel_questions.question_id')
                        ->whereColumn('duel_questions.duel_id', 'duels.id')
                        ->where('questions.theme', $sponsor->theme))
                    ->count();
            }

            // Ce qui est mesuré à la place des « défis partagés » : le partage se fait hors du serveur.
            $metrics['challenges_accepted'] = $duels->where('mode', 'challenge')->where('state', '!=', 'cancelled')->count();
        }

        $tournaments = Tournament::where('sponsor_id', $sponsor->id)->orderBy('starts_at')->orderBy('id')
            ->withCount(['entries', 'entries as played_count' => fn ($query) => $query->whereNotNull('duel_id')])
            ->get()
            ->map(fn (Tournament $tournament) => [
                'name' => $tournament->name,
                'starts_at' => $tournament->starts_at->toIso8601ZuluString(),
                'entries' => $tournament->entries_count,
                'played' => $tournament->played_count,
            ])->all();

        return ['metrics' => $metrics, 'tournaments' => $tournaments];
    }

    /**
     * Fige le bilan de chaque sponsor signé ou payé de la saison, et celui de son sponsor principal
     * (seasons.sponsor_id) même si sa fiche n'y est pas rattachée. Appelé par Seasons::close, dans sa transaction.
     * Un bilan déjà figé ne se réécrit pas.
     */
    public function freeze(Season $season): void
    {
        $sponsors = Sponsor::whereIn('status', self::STATUSES)
            ->where(fn ($query) => $query->where('season_id', $season->id)->orWhere('id', $season->sponsor_id))
            ->orderBy('id')->get();

        foreach ($sponsors as $sponsor) {
            $report = SponsorReport::firstOrCreate(
                ['sponsor_id' => $sponsor->id],
                ['season_id' => $season->id, 'metrics' => $this->measure($sponsor, $season->id), 'frozen_at' => now()],
            );

            if ($report->wasRecentlyCreated) {
                Audit::record('sponsor_report.frozen', $sponsor, null, ['name' => $sponsor->name, 'season' => $season->name]);
            }
        }
    }

    /**
     * Le bilan à montrer : figé s'il l'est (frozen_at renseigné), sinon calculé à l'instant, donc provisoire.
     * Les lots sont toujours ceux du moment, avec leur statut et sans leur gagnant.
     *
     * @return array<string, mixed> la forme de GET /partner/reports/sponsors/{sponsor}
     */
    public function report(Sponsor $sponsor): array
    {
        $frozen = SponsorReport::where('sponsor_id', $sponsor->id)->first();
        // Figé, le bilan garde la saison qu'il mesure, même si la fiche a été rattachée ailleurs depuis.
        $season = $frozen ? Season::find($frozen->season_id) : $sponsor->season;

        return [
            'sponsor' => $sponsor->name,
            'tier' => $sponsor->tier,
            'season' => $season ? [
                'name' => $season->name,
                'starts_on' => $season->starts_on->toDateString(),
                'ends_on' => $season->ends_on->toDateString(),
            ] : null,
            'frozen_at' => $frozen?->frozen_at->toIso8601ZuluString(),
            ...($frozen->metrics ?? $this->measure($sponsor)),
            'rewards' => Reward::where('sponsor_id', $sponsor->id)->orderBy('id')->get()
                ->map(fn (Reward $reward) => ['name' => $reward->label, 'status' => $reward->status])->all(),
        ];
    }

    /**
     * Le bilan qu'une clé d'API a le droit de lire, ou rien : seulement celui du sponsor auquel elle est liée
     * (une clé sans sponsor n'en lit aucun), et seulement une fois figé.
     *
     * @return array<string, mixed>|null
     */
    public function forKey(ApiKey $key, Sponsor $sponsor): ?array
    {
        if ($key->sponsor_id !== $sponsor->id) {
            return null;
        }

        $report = $this->report($sponsor);

        return $report['frozen_at'] === null ? null : $report;
    }

    /** Le bilan en texte, pour « Copier le bilan » : une mesure absente n'a pas de ligne. */
    public function text(array $report): string
    {
        $count = fn (int $value): string => number_format($value, 0, ',', ' ');

        $lines = [
            __('admin.sponsor_reports.text.title', ['sponsor' => $report['sponsor']]),
            __('admin.sponsor_reports.text.season', [
                'season' => $report['season']['name'] ?? __('admin.none'),
                'tier' => __("admin.sponsors.tiers.{$report['tier']}"),
            ]),
            $this->stamp($report),
            '',
            __('admin.sponsor_reports.text.audience'),
        ];

        foreach ($report['metrics'] as $metric => $value) {
            $lines[] = __("admin.sponsor_reports.metrics.{$metric}").' : '.$count($value);
        }

        $rewards = array_map(fn (array $reward) => $reward['name'].' ('.mb_strtolower(__("admin.rewards.statuses.{$reward['status']}")).')', $report['rewards']);
        $tournaments = array_map(fn (array $tournament) => __('admin.sponsor_reports.text.tournament', [
            'name' => $tournament['name'], 'entries' => $count($tournament['entries']), 'played' => $count($tournament['played']),
        ]), $report['tournaments']);

        return implode("\n", [
            ...$lines,
            '',
            __('admin.sponsor_reports.text.rewards').' : '.($rewards ? implode(' ; ', $rewards) : __('admin.sponsor_reports.text.none')),
            __('admin.sponsor_reports.text.tournaments').' : '.($tournaments ? implode(' ; ', $tournaments) : __('admin.sponsor_reports.text.none')),
        ]);
    }

    /** « Provisoire » tant que le bilan n'est pas figé, sinon la date du gel, à l'heure de Cotonou. */
    public function stamp(array $report): string
    {
        return $report['frozen_at'] === null
            ? __('admin.sponsor_reports.provisional')
            : __('admin.sponsor_reports.frozen', ['date' => Carbon::parse($report['frozen_at'])->timezone(config('duel.timezone'))->format('d/m/Y')]);
    }
}
