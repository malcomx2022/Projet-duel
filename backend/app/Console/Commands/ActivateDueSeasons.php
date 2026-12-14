<?php

namespace App\Console\Commands;

use App\Models\Season;
use App\Services\Seasons;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Active la saison programmée dont la période a commencé, à l'heure de Cotonou. Lancée par le planificateur
 * (routes/console.php) ; sans effet s'il n'y a rien à faire, donc rejouable. La clôture, elle, reste manuelle :
 * elle ne se défait pas.
 */
class ActivateDueSeasons extends Command
{
    protected $signature = 'seasons:activate-due';

    protected $description = 'Active la saison programmée dont le premier jour est arrivé (heure de Cotonou).';

    public function handle(Seasons $seasons): int
    {
        $today = now(config('duel.timezone'))->toDateString();

        // « Commencée et pas finie », plutôt que « commence aujourd'hui » : si le serveur était arrêté
        // à minuit, la saison s'active au premier passage suivant.
        $season = Season::query()
            ->where('status', 'scheduled')
            ->where('country', config('duel.country'))
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->orderBy('starts_on')
            ->first();

        if (! $season) {
            // La clôture reste manuelle (elle fige les bilans et ne se défait pas) : une saison échue continue de créditer
            // ses villes tant que personne ne la clôt. On le dit à l'équipe une fois par jour, au niveau erreur. Quand une
            // saison attend de démarrer, le refus d'activation plus bas le dit déjà.
            $overdue = Season::active();
            if ($overdue !== null && $overdue->ends_on->toDateString() < $today && Cache::add("season-overdue:{$overdue->id}:{$today}", true, now()->addDay())) {
                Log::error("Saison « {$overdue->name} » finie le {$overdue->ends_on->format('d/m/Y')} et toujours active : ses villes reçoivent encore des points. Clore la saison dans l'administration.");
            }

            return self::SUCCESS;
        }

        try {
            // L'activation passe par le même service que le bouton de l'administration ; le modèle l'écrit au journal.
            $seasons->activate($season);
        } catch (DomainException $e) {
            // Une autre saison est encore active : quelqu'un doit la clore. On le dit à l'équipe (niveau erreur) une fois
            // par jour, sans rien forcer : la commande repasse toutes les 15 minutes, l'alerte n'en regroupe que 10.
            $message = "Saison « {$season->name} » non activée : {$e->getMessage()}";
            Cache::add("season-not-activated:{$season->id}:{$today}", true, now()->addDay())
                ? Log::error($message)
                : Log::warning($message);
            $this->warn($e->getMessage());

            return self::SUCCESS;
        }

        $this->info("Saison « {$season->name} » activée.");

        return self::SUCCESS;
    }
}
