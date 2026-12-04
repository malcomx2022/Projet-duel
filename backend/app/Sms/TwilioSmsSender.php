<?php

namespace App\Sms;

use Illuminate\Support\Facades\Http;
use LogicException;
use RuntimeException;

/** Twilio, par son API REST (Messages). De rechange : pas essayé contre un vrai compte. */
class TwilioSmsSender implements SmsSender
{
    public function __construct(
        private readonly string $accountSid,
        private readonly string $authToken,
        private readonly string $from,
    ) {}

    public function send(string $phone, string $message): void
    {
        if ($this->accountSid === '' || $this->authToken === '' || $this->from === '') {
            throw new LogicException('Twilio : TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN et TWILIO_FROM sont à poser dans l\'environnement du serveur.');
        }

        $response = Http::timeout(15)->connectTimeout(5)->asForm()
            ->withBasicAuth($this->accountSid, $this->authToken)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$this->accountSid}/Messages.json", [
                'From' => $this->from,
                'To' => $phone,
                'Body' => $message,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException("Twilio : envoi refusé (HTTP {$response->status()}).");
        }
    }
}
