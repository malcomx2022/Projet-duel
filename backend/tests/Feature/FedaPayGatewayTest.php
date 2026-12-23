<?php

use App\Models\Payment;
use App\Payments\FedaPayGateway;
use App\Payments\GatewayUnavailable;
use App\Payments\InvalidWebhookSignature;
use App\Payments\PaymentGateway;
use App\Payments\TransactionNotFound;
use App\Services\Trails;
use FedaPay\HttpClient\ClientInterface;
use FedaPay\Requestor;

// Lot 5, groupe B : la passerelle FedaPay, contre un client HTTP simulé. Aucun appel ne sort du poste :
// ces tests prouvent notre usage de la bibliothèque, pas le comportement réel de FedaPay.

afterEach(fn () => Requestor::setHttpClient(null));

function fedapay(string $webhookSecret = 'wh_sandbox_test'): FedaPayGateway
{
    return new FedaPayGateway('sk_sandbox_test', $webhookSecret, 'sandbox');
}

/** Remplace le client HTTP de la bibliothèque : il rend les réponses données, dans l'ordre, et note les appels. */
function fedapayHttp(array ...$responses): object
{
    $client = new class($responses) implements ClientInterface
    {
        public array $calls = [];

        public function __construct(private array $responses) {}

        public function request($method, $absUrl, $params, $headers)
        {
            $this->calls[] = ['method' => strtolower($method), 'url' => $absUrl, 'params' => $params];
            [$code, $body] = array_shift($this->responses);

            return [json_encode($body), $code, []];
        }
    };
    Requestor::setHttpClient($client);

    return $client;
}

function fedapaySignature(string $payload, string $secret = 'wh_sandbox_test', ?int $at = null): string
{
    $at ??= time();

    return "t={$at},s=".hash_hmac('sha256', "{$at}.{$payload}", $secret);
}

it('ouvre une transaction et rend l\'adresse de la page de paiement', function () {
    $http = fedapayHttp(
        [200, ['v1/transaction' => ['id' => 4821, 'status' => 'pending', 'klass' => 'v1/transaction']]],
        [200, ['token' => 'tok_1', 'url' => 'https://sandbox-process.fedapay.com/tok_1']],
    );
    $payment = Payment::factory()->create(['amount' => 100]);

    $opened = fedapay()->create($payment);

    expect($opened->reference)->toBe('4821')
        ->and($opened->status)->toBe(Payment::PENDING)
        ->and($opened->checkoutUrl)->toBe('https://sandbox-process.fedapay.com/tok_1')
        ->and($http->calls)->toHaveCount(2)
        ->and($http->calls[0]['method'])->toBe('post')
        ->and($http->calls[0]['url'])->toStartWith('https://sandbox-api.fedapay.com/')->toEndWith('/transactions')
        ->and($http->calls[0]['params'])->toMatchArray([
            'amount' => 100,
            'currency' => ['iso' => 'XOF'],
            'custom_metadata' => ['payment_id' => $payment->id],
        ])
        ->and($http->calls[0]['params'])->not->toHaveKey('customer')
        ->and($http->calls[1]['url'])->toEndWith('/transactions/4821/token');
});

it('ramène les statuts de FedaPay aux quatre du projet', function (string $fedapay, string $ours) {
    fedapayHttp([200, ['v1/transaction' => ['id' => 4821, 'status' => $fedapay, 'mode' => 'mtn_open', 'klass' => 'v1/transaction']]]);

    expect(fedapay()->fetch('4821'))
        ->status->toBe($ours)
        ->providerStatus->toBe($fedapay)
        ->method->toBe('mtn_open');
})->with([
    ['pending', Payment::PENDING],
    ['approved', Payment::SUCCEEDED],
    ['transferred', Payment::SUCCEEDED],
    ['approved_partially_refunded', Payment::SUCCEEDED],
    ['refunded', Payment::REFUNDED],
    ['declined', Payment::FAILED],
    ['canceled', Payment::FAILED],
    ['un_statut_nouveau', Payment::PENDING],
]);

it('signale la panne quand FedaPay répond par une erreur', function () {
    fedapayHttp([500, ['message' => 'Erreur interne']]);
    expect(fn () => fedapay()->fetch('4821'))->toThrow(GatewayUnavailable::class);

    fedapayHttp([401, ['message' => 'Clé invalide']]);
    expect(fn () => fedapay()->create(Payment::factory()->create()))->toThrow(GatewayUnavailable::class);
});

it('lit la transaction d\'un webhook bien signé', function () {
    $payload = json_encode(['name' => 'transaction.approved', 'entity' => ['id' => 4821, 'status' => 'approved']]);

    expect(fedapay()->webhookReference($payload, fedapaySignature($payload)))->toBe('4821');
});

it('ignore un événement qui ne concerne pas une transaction', function () {
    $payload = json_encode(['name' => 'customer.created', 'entity' => ['id' => 77]]);

    expect(fedapay()->webhookReference($payload, fedapaySignature($payload)))->toBe('');
});

it('refuse un webhook mal signé', function (string $case) {
    $payload = json_encode(['name' => 'transaction.approved', 'entity' => ['id' => 4821]]);
    $signature = match ($case) {
        'sans signature' => null,
        'autre secret' => fedapaySignature($payload, 'un-autre-secret'),
        'corps modifié' => fedapaySignature($payload.' '),
        'trop ancien' => fedapaySignature($payload, at: time() - 3600),
        'illisible' => 'pas une signature',
        'sans valeur' => 't',
        'signature sans valeur' => 't=1,s',
    };

    expect(fn () => fedapay()->webhookReference($payload, $signature))->toThrow(InvalidWebhookSignature::class);
})->with(['sans signature', 'autre secret', 'corps modifié', 'trop ancien', 'illisible', 'sans valeur', 'signature sans valeur']);

it('refuse tout webhook quand le secret n\'est pas configuré', function () {
    $payload = json_encode(['name' => 'transaction.approved', 'entity' => ['id' => 4821]]);

    expect(fn () => fedapay('')->webhookReference($payload, fedapaySignature($payload, '')))->toThrow(InvalidWebhookSignature::class);
});

it('appelle l\'adresse de production en mode « live »', function () {
    $http = fedapayHttp(
        [200, ['v1/transaction' => ['id' => 4821, 'status' => 'pending', 'klass' => 'v1/transaction']]],
        [200, ['token' => 'tok_1', 'url' => 'https://process.fedapay.com/tok_1']],
        [200, ['v1/transaction' => ['id' => 4821, 'status' => 'approved', 'mode' => 'mtn_open', 'klass' => 'v1/transaction']]],
    );
    $live = new FedaPayGateway('sk_live_x', 'wh_live_x', 'live');

    expect($live->create(Payment::factory()->create())->checkoutUrl)->toBe('https://process.fedapay.com/tok_1')
        ->and($live->fetch('4821')->status)->toBe(Payment::SUCCEEDED)
        ->and($http->calls)->toHaveCount(3)
        ->each(fn ($call) => $call->url->toStartWith('https://api.fedapay.com/'));
});

it('refuse, sans aucun appel, une clé d\'un autre mode ou un mode inconnu', function (string $key, string $environment) {
    $http = fedapayHttp();
    $gateway = new FedaPayGateway($key, 'wh', $environment);

    // Une panne propre (502, payments:expire continue), pas une erreur 500.
    expect(fn () => $gateway->create(new Payment))->toThrow(GatewayUnavailable::class)
        ->and(fn () => $gateway->fetch('4821'))->toThrow(GatewayUnavailable::class)
        ->and($http->calls)->toBeEmpty();
})->with([
    'clé d\'essai en live' => ['sk_sandbox_x', 'live'],
    'clé live en bac à sable' => ['sk_live_x', 'sandbox'],
    'mode mal écrit' => ['sk_live_x', 'Live'],
    'mode vide' => ['sk_live_x', ''],
]);

it('exige la clé, au moment d\'appeler FedaPay', function () {
    $keyless = new FedaPayGateway('', 'wh', 'sandbox');

    expect(fn () => $keyless->create(new Payment))->toThrow(LogicException::class)
        ->and(fn () => $keyless->fetch('4821'))->toThrow(LogicException::class);
});

it('laisse finir un duel quand FedaPay n\'a pas de clé', function () {
    // Répétition du 4 décembre : la fin d'un duel construit Trails, donc Payments et la passerelle ;
    // une passerelle qui refusait dès sa construction faisait répondre 500 à GET /duels/{id}.
    config(['payments.driver' => 'fedapay', 'payments.fedapay.secret_key' => '', 'payments.fedapay.webhook_secret' => '']);

    expect(app(Trails::class))->toBeInstanceOf(Trails::class);
});

it('se branche par PAYMENT_DRIVER=fedapay', function () {
    config(['payments.driver' => 'fedapay', 'payments.fedapay.secret_key' => 'sk_sandbox_test']);

    expect(app(PaymentGateway::class))->toBeInstanceOf(FedaPayGateway::class)->name()->toBe('fedapay');
});

it('distingue une transaction introuvable d\'une panne', function () {
    fedapayHttp([404, ['message' => 'Transaction introuvable']]);

    expect(fn () => fedapay()->fetch('4821'))->toThrow(TransactionNotFound::class);
});
