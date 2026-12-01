<?php

namespace App\Console\Commands;

use App\Services\Webhooks;
use Illuminate\Console\Command;

class SweepWebhookDeliveries extends Command
{
    protected $signature = 'webhooks:sweep';

    protected $description = 'Remet en file les envois de webhook restés en attente (tâche perdue). Planifiée toutes les quinze minutes.';

    public function handle(Webhooks $webhooks): int
    {
        $this->line($webhooks->requeueStale().' envoi(s) de webhook remis en file.');

        return self::SUCCESS;
    }
}
