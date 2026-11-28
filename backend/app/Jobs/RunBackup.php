<?php

namespace App\Jobs;

use App\Services\Audit;
use DomainException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Sauvegarde lancée à la main depuis « État du système ». En file d'attente : elle peut durer plusieurs
 * minutes. Unique : deux clics ne lancent pas deux sauvegardes à la fois.
 */
class RunBackup implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // ponytail: 80 s, sous le « retry_after » de la file (90 s), sinon la tâche serait relancée en double.
    // Quand la sauvegarde manuelle approchera cette durée : lui donner sa propre file, au délai plus long.
    // La sauvegarde de la nuit, lancée par le planificateur, n'a pas cette limite.
    public int $timeout = 80;

    public int $uniqueFor = 120;

    public function handle(): void
    {
        // L'échec est déjà au journal (commande backup:run) ; l'exception le range aussi parmi les tâches en échec.
        if (Artisan::call('backup:run') !== 0) {
            throw new DomainException('La sauvegarde de la base a échoué : '.trim(Artisan::output()));
        }
    }

    /**
     * La file a interrompu la tâche (délai dépassé, travailleur tué) : la commande n'a pas pu écrire son échec
     * au journal, on le fait ici. Un échec de la commande elle-même (DomainException) y est déjà.
     */
    public function failed(?Throwable $exception): void
    {
        if (! $exception instanceof DomainException) {
            Audit::record('backup.failed', after: ['error' => 'Sauvegarde manuelle interrompue : '.($exception?->getMessage() ?? 'cause inconnue')]);
        }
    }
}
