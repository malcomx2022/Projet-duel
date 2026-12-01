<?php

namespace App\Console\Commands;

use App\Services\Notifications;
use Illuminate\Console\Command;

class DispatchNotifications extends Command
{
    protected $signature = 'notifications:dispatch';

    protected $description = 'Envoie les campagnes de notifications programmées dont l\'heure est venue. Planifiée chaque minute.';

    public function handle(Notifications $notifications): int
    {
        foreach ($notifications->dispatchDue() as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
