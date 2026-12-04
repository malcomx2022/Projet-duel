<?php

use Illuminate\Support\Facades\Log;

// Webhook de textbee : signature d'après https://textbee.dev/docs/webhooks (4 décembre 2026).

const TEXTBEE_SECRET = 'secret-de-recette-de-vingt-caracteres';

beforeEach(function () {
    config(['sms.textbee.webhook_secret' => TEXTBEE_SECRET]);
    Log::spy();
});

function textbeeEvent(array $overrides = []): array
{
    return $overrides + [
        'smsId' => '66f7c4d0e1f2a3b4c5d6e7f8',
        'message' => 'Duel Bénin : votre code est 482913.',
        'deviceId' => '664a9b8cd0e1f2a3b4c5d6e7',
        'webhookEvent' => 'MESSAGE_FAILED',
        'idempotencyKey' => '9e1a3c5b-7d9f-4e2a-b4c6-8f0a2c4e6b8d',
        'smsBatchId' => '66f7c4cfe1f2a3b4c5d6e7f0',
        'status' => 'failed',
        'recipient' => '+2290152227890',
        'errorCode' => '4',
        'errorName' => 'NO_SERVICE',
        'errorMessage' => 'The phone has no mobile service.',
        'failedAt' => '2026-12-04T10:05:42.000Z',
    ];
}

function postTextbee(array $event, ?string $secret = TEXTBEE_SECRET, ?int $at = null)
{
    $body = json_encode($event);
    $at ??= time();
    $headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json'];
    if ($secret !== null) {
        $headers['X-Textbee-Signature'] = "t={$at},v1=".hash_hmac('sha256', "{$at}.{$body}", $secret);
    }

    return test()->call('POST', '/api/v1/webhooks/sms/textbee', [], [], [], test()->transformHeadersToServerVars($headers), $body);
}

it('alerte l\'équipe sur MESSAGE_FAILED, sans le code ni le numéro entier', function () {
    postTextbee(textbeeEvent())->assertOk()->assertJsonPath('data.received', true);

    Log::shouldHaveReceived('alert')->once()->withArgs(function (string $message, array $context) {
        $logged = json_encode($context);

        return $context['erreur'] === 'NO_SERVICE' && $context['lot'] === '66f7c4cfe1f2a3b4c5d6e7f0'
            && ! str_contains($logged, '482913') && ! str_contains($logged, '0152227890');
    });
});

it('n\'alerte qu\'une fois quand textbee rejoue le même événement', function () {
    postTextbee(textbeeEvent())->assertOk();
    postTextbee(textbeeEvent())->assertOk();

    Log::shouldHaveReceived('alert')->once();
});

it('reçoit les autres événements sans alerte', function () {
    postTextbee(textbeeEvent(['webhookEvent' => 'MESSAGE_DELIVERED', 'status' => 'delivered']))->assertOk();

    Log::shouldNotHaveReceived('alert');
});

it('refuse une signature absente, fausse ou trop ancienne', function (?string $secret, ?int $at) {
    postTextbee(textbeeEvent(), $secret, $at)->assertStatus(400);

    Log::shouldNotHaveReceived('alert');
})->with([
    'absente' => [null, null],
    'autre secret' => ['un-autre-secret-de-vingt-caracteres', null],
    'trop ancienne' => [TEXTBEE_SECRET, time() - 400],
]);

it('refuse tout quand le secret n\'est pas configuré', function () {
    config(['sms.textbee.webhook_secret' => '']);

    postTextbee(textbeeEvent(), '')->assertStatus(400);
    Log::shouldNotHaveReceived('alert');
});
