<?php

use App\Exceptions\CouponRefused;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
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

it('regroupe les délais dépassés, qui ne diffèrent que par leurs millisecondes', function () {
    Http::fake();

    teamChannel()->error('cURL error 28: Operation timed out after 5001 milliseconds with 0 bytes received for https://eu.i.posthog.com/batch/');
    teamChannel()->error('cURL error 28: Operation timed out after 5003 milliseconds with 0 bytes received for https://eu.i.posthog.com/batch/');

    Http::assertSentCount(2); // une seule alerte, vers Telegram et Discord
});

it('n\'envoie ni la requête SQL, ni la valeur fautive, ni l\'identifiant du joueur', function () {
    Http::fake();
    $e = new QueryException('pgsql', 'insert into "players" ("phone") values (?)', ['+22990000001'], new PDOException(
        "SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"players_phone_unique\"\nDETAIL:  Key (phone)=(+22990000001) already exists."
    ));

    teamChannel()->error($e->getMessage(), ['userId' => 42, 'exception' => $e]);

    Http::assertSent(fn (Request $r) => isset($r['text'])
        && str_contains($r['text'], 'players_phone_unique')
        && str_contains($r['text'], 'SQL masquée')
        && str_contains($r['text'], 'Illuminate\\\\Database\\\\QueryException · TeamAlertTest.php:')
        && ! str_contains($r['text'], '22990000001')
        && ! str_contains($r['text'], 'userId'));
});

it('alerte quand même, une seule fois, et ne casse pas la journalisation quand le cache (Redis) est en panne', function () {
    Http::fake();
    Cache::shouldReceive('add')->andThrow(new RuntimeException('Connection refused [tcp://redis:6379]'));

    teamChannel()->error('Redis injoignable : alerte de secours.');
    teamChannel()->error('Redis injoignable : alerte de secours.');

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
