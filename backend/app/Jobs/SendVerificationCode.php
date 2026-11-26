<?php

namespace App\Jobs;

use App\Sms\SmsSender;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envoie le code de vérification par SMS, hors de la requête du joueur : un fournisseur lent ne le fait pas attendre.
 * La tâche porte le code en clair, le temps de l'envoyer : elle est chiffrée dans la file d'attente.
 */
class SendVerificationCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $phone, public string $code, public string $locale) {}

    public function handle(SmsSender $sender): void
    {
        $sender->send($this->phone, __('sms.verification_code', ['code' => $this->code], $this->locale));
    }
}
