<?php

namespace App\Sms;

use Illuminate\Support\Facades\Http;
use LogicException;
use RuntimeException;

/**
 * textbee.dev : l'API remet le SMS à un téléphone Android qui l'envoie avec sa carte SIM
 * (https://textbee.dev/docs/sending-sms/sending-sms, lu le 4 décembre 2026).
 *
 * Une réponse 200 veut dire « mis en file », pas « remis » : un téléphone éteint garde le message jusqu'à son retour.
 * Une erreur lève une exception : la tâche qui envoie réessaie (SendVerificationCode, SendCampaignNotification).
 */
class TextbeeSmsSender implements SmsSender
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly string $deviceId,
    ) {}

    public function send(string $phone, string $message): void
    {
        // Vérifié à l'envoi, pas à la construction : une clé manquante ne doit casser que l'envoi.
        if ($this->apiKey === '') {
            throw new LogicException('textbee : TEXTBEE_API_KEY manque dans l\'environnement du serveur.');
        }

        $response = Http::timeout(15)->connectTimeout(5)
            ->withHeaders(['x-api-key' => $this->apiKey])
            ->post(rtrim($this->baseUrl, '/').'/gateway/send-sms', array_filter([
                'recipients' => [$phone], // E.164 avec « + » : textbee n'ajoute pas l'indicatif du pays
                'message' => $message,
                'deviceId' => $this->deviceId,
            ]));

        // Ni le corps ni le numéro dans le message : il finit dans failed_jobs et les journaux.
        if (! $response->successful()) {
            throw new RuntimeException("textbee : envoi refusé (HTTP {$response->status()}).");
        }
    }
}
