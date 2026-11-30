<?php

namespace App\Console\Commands;

use App\Services\Tournaments;
use Illuminate\Console\Command;

class TickTournaments extends Command
{
    protected $signature = 'tournaments:tick';

    protected $description = 'Ouvre les tournois dont l\'heure est venue et clôt ceux dont la fenêtre est passée. Planifiée chaque minute.';

    public function handle(Tournaments $tournaments): int
    {
        foreach ($tournaments->tick() as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
