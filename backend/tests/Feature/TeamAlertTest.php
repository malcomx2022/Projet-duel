<?php

use App\Exceptions\CouponRefused;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// Canal « team » : Telegram et Discord simulés, aucun appel ne sort du poste.

// Le canal tel que config/logging.php le déclare (niveau compris), avec des identifiants de test.
function teamChannel(string $token = 'tok', string $chat = '-100', string $discord = 'https://discord.com/api/webhooks/1/abc')
{
    return Log::build(array_replace_recursive(config('logging.channels.team'), [
        'handler_with' => ['telegramToken' => $token, 'telegramChatId' => $chat, 'discordWebhookUrl' => $discord, 'label' => 'Duel Bénin · testing'],
    ]));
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

it('transmet une erreur : sauvegarde ratée, saison non activée, exception non rattrapée', function () {
    Http::fake();

    teamChannel()->error('Sauvegarde de la base : pg_dump a échoué.');

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r) => str_contains($r['text'] ?? '', 'ERROR : Sauvegarde de la base'));
});

it('ne transmet rien sous le niveau erreur', function () {
    Http::fake();

    teamChannel()->warning('Tirage en repli : la banque ne permet pas un tirage complet.');

    Http::assertNothingSent();
});

it('regroupe les erreurs qui ne diffèrent qu\'après le centième caractère (une base en panne, requête après requête)', function () {
    Http::fake();

    $outage = 'SQLSTATE[08006] [7] connection to server at "postgres" (172.18.0.3), port 5432 failed: Connection refused (SQL: ';
    teamChannel()->error($outage.'select * from "players" where "id" = 1)');
    teamChannel()->error($outage.'select * from "duels" where "id" = 2)');

    Http::assertSentCount(2); // une seule alerte, vers Telegram et Discord
});

it('ne signale pas un coupon refusé, qui est une réponse normale au joueur', function () {
    $handler = app(ExceptionHandler::class);

    expect($handler->shouldReport(new CouponRefused(409, 'already_used')))->toBeFalse()
        ->and($handler->shouldReport(new RuntimeException('Erreur inattendue')))->toBeTrue();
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
