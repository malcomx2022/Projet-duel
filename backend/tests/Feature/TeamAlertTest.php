<?php

use App\Logging\TeamAlertHandler;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// Canal « team » : Telegram et Discord simulés, aucun appel ne sort du poste.

function teamChannel(string $token = 'tok', string $chat = '-100', string $discord = 'https://discord.com/api/webhooks/1/abc')
{
    return Log::build([
        'driver' => 'monolog',
        'level' => 'alert',
        'handler' => TeamAlertHandler::class,
        'handler_with' => ['telegramToken' => $token, 'telegramChatId' => $chat, 'discordWebhookUrl' => $discord, 'label' => 'Duel Bénin · testing'],
    ]);
}

it('envoie une alerte sur Telegram et sur Discord', function () {
    Http::fake();

    teamChannel()->alert('Plafond quotidien de SMS atteint.', ['plafond' => 2000]);

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.telegram.org/bottok/sendMessage'
        && $r['chat_id'] === '-100'
        && str_contains($r['text'], '[Duel Bénin · testing] ALERT : Plafond quotidien de SMS atteint.')
        && str_contains($r['text'], '"plafond":2000'));
    Http::assertSent(fn (Request $r) => $r->url() === 'https://discord.com/api/webhooks/1/abc' && str_contains($r['content'], 'Plafond'));
});

it('ne transmet rien sous le niveau alerte', function () {
    Http::fake();

    teamChannel()->error('Une erreur ordinaire.');

    Http::assertNothingSent();
});

it('n\'envoie la même alerte qu\'une fois par dix minutes', function () {
    Http::fake();

    teamChannel()->alert('Banque de questions insuffisante pour un tirage.');
    teamChannel()->alert('Banque de questions insuffisante pour un tirage.');
    $this->travel(11)->minutes();
    teamChannel()->alert('Banque de questions insuffisante pour un tirage.');

    Http::assertSentCount(4);
});

it('ignore une cible sans identifiants', function () {
    Http::fake();

    teamChannel(token: '', discord: '')->alert('Rien ne part.');

    Http::assertNothingSent();
});

it('ne casse pas la requête quand Telegram ou Discord est en panne', function () {
    Http::fake(fn () => throw new ConnectionException('injoignable'));

    teamChannel()->alert('Alerte pendant une panne.');

    expect(true)->toBeTrue();
});
