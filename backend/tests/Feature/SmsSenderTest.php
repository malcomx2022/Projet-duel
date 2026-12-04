<?php

use App\Sms\InfobipSmsSender;
use App\Sms\LogSmsSender;
use App\Sms\SmsSender;
use App\Sms\TextbeeSmsSender;
use App\Sms\TwilioSmsSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

// Pilotes SMS contre un serveur HTTP simulé : ils prouvent la forme de nos appels, pas le comportement réel
// des fournisseurs. textbee d'après sa documentation du 4 décembre 2026 ; Twilio et Infobip de rechange.

it('se branche par SMS_DRIVER, sans exiger de clé à la construction', function (string $driver, string $class) {
    config(['sms.driver' => $driver]);

    expect(app(SmsSender::class))->toBeInstanceOf($class);
})->with([
    ['log', LogSmsSender::class],
    ['textbee', TextbeeSmsSender::class],
    ['twilio', TwilioSmsSender::class],
    ['infobip', InfobipSmsSender::class],
]);

it('envoie par textbee', function () {
    Http::fake(['api.textbee.dev/*' => Http::response(['data' => ['success' => true, 'smsBatchId' => 'b1']])]);

    (new TextbeeSmsSender('https://api.textbee.dev/api/v1', 'cle', ''))->send('+22997000000', 'Code : 123456');

    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && $r->url() === 'https://api.textbee.dev/api/v1/gateway/send-sms'
        && $r->header('x-api-key') === ['cle']
        && $r->data() === ['recipients' => ['+22997000000'], 'message' => 'Code : 123456']);
});

it('vise l\'appareil choisi quand il est donné', function () {
    Http::fake();

    (new TextbeeSmsSender('https://api.textbee.dev/api/v1', 'cle', 'dev42'))->send('+22997000000', 'x');

    Http::assertSent(fn (Request $r) => $r['deviceId'] === 'dev42');
});

it('envoie par Twilio', function () {
    Http::fake();

    (new TwilioSmsSender('AC1', 'jeton', 'DuelBenin'))->send('+22997000000', 'x');

    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.twilio.com/2010-04-01/Accounts/AC1/Messages.json'
        && $r->hasHeader('Authorization', 'Basic '.base64_encode('AC1:jeton'))
        && $r->data() === ['From' => 'DuelBenin', 'To' => '+22997000000', 'Body' => 'x']);
});

it('envoie par Infobip, numéro sans « + »', function () {
    Http::fake();

    (new InfobipSmsSender('https://abc.api.infobip.com', 'cle', 'DuelBenin'))->send('+22997000000', 'x');

    Http::assertSent(fn (Request $r) => $r->url() === 'https://abc.api.infobip.com/sms/2/text/advanced'
        && $r->hasHeader('Authorization', 'App cle')
        && $r['messages'][0]['destinations'] === [['to' => '22997000000']]);
});

it('lève une exception sans le numéro quand le fournisseur refuse : la tâche réessaie', function (SmsSender $sender) {
    Http::fake(['*' => Http::response(['error' => 'Unauthorized, +22997000000'], 401)]);

    expect(fn () => $sender->send('+22997000000', 'x'))
        ->toThrow(fn (RuntimeException $e) => expect($e->getMessage())->toContain('HTTP 401')->not->toContain('22997'));
})->with([
    'textbee' => fn () => new TextbeeSmsSender('https://api.textbee.dev/api/v1', 'cle', ''),
    'twilio' => fn () => new TwilioSmsSender('AC1', 'jeton', 'DuelBenin'),
    'infobip' => fn () => new InfobipSmsSender('https://abc.api.infobip.com', 'cle', 'DuelBenin'),
]);

it('refuse d\'envoyer sans identifiants, sans appeler le fournisseur', function (SmsSender $sender) {
    Http::fake();

    expect(fn () => $sender->send('+22997000000', 'x'))->toThrow(LogicException::class);
    Http::assertNothingSent();
})->with([
    'textbee' => fn () => new TextbeeSmsSender('https://api.textbee.dev/api/v1', '', ''),
    'twilio' => fn () => new TwilioSmsSender('', '', ''),
    'infobip' => fn () => new InfobipSmsSender('', '', ''),
]);
