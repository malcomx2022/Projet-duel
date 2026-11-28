<?php

namespace App\Console\Commands;

use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sauvegarde complète de PostgreSQL (pg_dump, format personnalisé), copie hors du serveur si un disque
 * est configuré, puis purge des sauvegardes plus vieilles que la durée de conservation. Lancée chaque nuit
 * par le planificateur, et à la demande depuis « État du système ». Restauration : infra/README.md.
 */
class BackupDatabase extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Sauvegarde la base, la copie hors du serveur et purge les sauvegardes trop anciennes.';

    public function handle(): int
    {
        $db = config('database.connections.'.config('database.default'));
        $disk = Storage::disk('backups');
        $name = 'duel-benin-'.now('UTC')->format('Ymd-His').'.dump';
        $disk->makeDirectory('');
        $path = $disk->path($name);

        // Le mot de passe passe par l'environnement, jamais par la ligne de commande. Le fichier ne prend
        // son nom définitif qu'une fois complet : une sauvegarde interrompue ne passe pas pour bonne.
        try {
            $dump = Process::timeout(1800)->env(['PGPASSWORD' => (string) $db['password']])->run([
                'pg_dump', '--format=custom', '--no-owner',
                '--host='.$db['host'], '--port='.$db['port'], '--username='.$db['username'],
                '--file='.$path.'.part', $db['database'],
            ]);
        } catch (ProcessTimedOutException) {
            @unlink($path.'.part');

            return $this->giveUp('pg_dump : interrompu après 30 minutes.');
        }

        if ($dump->failed() || ! is_file($path.'.part')) {
            @unlink($path.'.part');

            return $this->giveUp('pg_dump : '.Str::limit(trim($dump->errorOutput()), 500));
        }

        rename($path.'.part', $path);
        $size = filesize($path);

        $offsiteName = config('backup.offsite_disk');
        $offsite = $offsiteName ? Storage::disk($offsiteName) : null;
        $copied = $offsite && rescue(fn () => $offsite->writeStream($name, fopen($path, 'r')), false) === true;

        // La purge ne suit qu'une sauvegarde réussie : un échec ne fait jamais disparaître les anciennes.
        $this->prune($disk);
        if ($copied) {
            rescue(fn () => $this->prune($offsite));
        }

        Audit::record('backup.created', after: ['file' => $name, 'size' => $size, 'offsite' => $copied]);

        if ($offsite && ! $copied) {
            return $this->giveUp("Sauvegarde {$name} faite, mais sa copie hors du serveur a échoué.", audit: false);
        }

        $this->info("Sauvegarde {$name} faite ({$size} octets)".($copied ? ', copiée hors du serveur.' : '.'));

        return self::SUCCESS;
    }

    private function prune(Filesystem $disk): void
    {
        $limit = now()->subDays(config('backup.keep_days'))->getTimestamp();

        // Une sauvegarde interrompue (processus tué) laisse un fichier « .part » : il part au bout d'un jour.
        $abandoned = now()->subDay()->getTimestamp();

        foreach ($disk->files() as $file) {
            $modified = $disk->lastModified($file);

            if ((str_ends_with($file, '.dump') && $modified < $limit) || (str_ends_with($file, '.dump.part') && $modified < $abandoned)) {
                $disk->delete($file);
            }
        }
    }

    private function giveUp(string $message, bool $audit = true): int
    {
        Log::error("Sauvegarde de la base : {$message}");
        if ($audit) {
            Audit::record('backup.failed', after: ['error' => $message]);
        }
        $this->error($message);

        return self::FAILURE;
    }
}
