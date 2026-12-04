<?php

namespace App\Sms;

use Illuminate\Support\Facades\Http;
use LogicException;
use RuntimeException;

/** Infobip, par son API SMS (sms/2/text/advanced). De rechange : pas essayé contre un vrai compte. */
class InfobipSmsSender implements SmsSender
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly string $from,
    ) {}

    public function send(string $phone, string $message): void
    {
        if ($this->baseUrl === '' || $this->apiKey === '' || $this->from === '') {
            throw new LogicException('Infobip : INFOBIP_BASE_URL, INFOBIP_API_KEY et INFOBIP_FROM sont à poser dans l\'environnement du serveur.');
        }

        $response = Http::timeout(15)->connectTimeout(5)
            ->withHeaders(['Authorization' => "App {$this->apiKey}"])
            ->post(rtrim($this->baseUrl, '/').'/sms/2/text/advanced', [
                'messages' => [[
                    'from' => $this->from,
                    'destinations' => [['to' => ltrim($phone, '+')]], // Infobip : indicatif sans « + »
                    'text' => $message,
                ]],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException("Infobip : envoi refusé (HTTP {$response->status()}).");
        }
    }
}
