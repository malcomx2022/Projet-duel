<?php

namespace App\Console\Commands;

use App\Services\Endpoints;
use Illuminate\Console\Command;

/**
 * Met le module « Points d'accès » à jour après un déploiement : une ligne par route nouvelle de l'API.
 * Rejouable : les réglages déjà faits ne bougent pas, et une route disparue est seulement signalée.
 * Avec --prune, la ligne d'une route disparue est supprimée : à lancer à la main, après le retrait voulu d'une route.
 */
class SyncApiEndpoints extends Command
{
    protected $signature = 'api:sync-endpoints {--prune : Supprime les lignes des routes disparues}';

    protected $description = "Ajoute aux points d'accès les routes nouvelles de l'API et signale celles qui ont disparu.";

    public function handle(Endpoints $endpoints): int
    {
        ['added' => $added, 'missing' => $missing] = $endpoints->sync($prune = (bool) $this->option('prune'));

        foreach ($added as $endpoint) {
            $this->info("Ajouté : {$endpoint}");
        }
        foreach ($missing as $endpoint) {
            $this->warn('Route disparue, réglage '.($prune ? 'supprimé' : 'gardé')." : {$endpoint}");
        }
        $this->line(count($added).' ajouté(s), '.count($missing).' disparu(s).');

        return self::SUCCESS;
    }
}
