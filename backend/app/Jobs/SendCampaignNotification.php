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

    public function __construct(public int $campaignId, public string $playerId) {}

    public function handle(Notifications $notifications, SmsSender $sender): void
    {
        $notifications->deliver($this->campaignId, $this->playerId, $sender);
    }
}
