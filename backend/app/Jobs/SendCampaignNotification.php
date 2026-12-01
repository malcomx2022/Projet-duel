<?php

namespace App\Jobs;

use App\Services\Notifications;
use App\Sms\SmsSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envoie une campagne à un joueur. La tâche ne porte que deux identifiants : le numéro se lit au moment
 * de l'envoi, et un joueur désabonné entre-temps n'est pas joint.
 */
class SendCampaignNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Secondes d'attente avant le deuxième, puis le troisième essai : un fournisseur en panne a le temps de revenir. */
    public array $backoff = [60, 300];

    public function __construct(public int $campaignId, public string $playerId)
    {
        // File à part (config/horizon.php) : une campagne ne retarde jamais le code de vérification du téléphone.
        $this->onQueue('campaigns');
    }

    public function handle(Notifications $notifications, SmsSender $sender): void
    {
        $notifications->deliver($this->campaignId, $this->playerId, $sender);
    }
}
