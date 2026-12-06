<?php

namespace App\Payments;

use App\Models\Payment;
use Illuminate\Support\Str;
use LogicException;

/**
 * Agrégateur simulé, en mémoire : les tests y décident du sort d'une transaction (settle) et de la panne (down).
 * Refusé en production : il « encaisserait » sans argent. Le refus est à l'appel, pas à la construction : la
 * passerelle se construit aussi à la fin de chaque duel (Trails), qui ne doit pas tomber pour autant.
 */
class FakeGateway implements PaymentGateway
{
    public const SECRET = 'fake-webhook-secret';

    /** @var array<string, GatewayTransaction> Transactions ouvertes, par référence */
    public static array $transactions = [];

    public static bool $down = false;

    public static function reset(): void
    {
        self::$transactions = [];
        self::$down = false;
    }

    /** Fixe le statut qu'une prochaine lecture renverra. */
    public static function settle(string $reference, string $status, ?string $method = 'MTN MoMo'): void
    {
        self::$transactions[$reference] = new GatewayTransaction($reference, $status, "fake_{$status}", $method);
    }

    /** Corps et signature d'un webhook valide pour cette transaction. */
    public static function webhook(string $reference): array
    {
        $payload = json_encode(['reference' => $reference]);

        return [$payload, hash_hmac('sha256', $payload, self::SECRET)];
    }

    public function name(): string
    {
        return 'fake';
    }

    public function signatureHeader(): string
    {
        return 'X-Fake-Signature';
    }

    public function create(Payment $payment): GatewayTransaction
    {
        $this->failIfDown();
        $reference = 'FAKE-'.Str::ulid();
        self::$transactions[$reference] = new GatewayTransaction($reference, Payment::PENDING, 'fake_pending');

        return new GatewayTransaction($reference, Payment::PENDING, 'fake_pending', null, "https://fake.test/pay/{$reference}");
    }

    public function fetch(string $reference): GatewayTransaction
    {
        $this->failIfDown();

        return self::$transactions[$reference] ?? throw new TransactionNotFound("Transaction inconnue : {$reference}");
    }

    public function webhookReference(string $payload, ?string $signature): string
    {
        if ($signature === null || ! hash_equals(hash_hmac('sha256', $payload, self::SECRET), $signature)) {
            throw new InvalidWebhookSignature;
        }

        return (string) (json_decode($payload, true)['reference'] ?? '');
    }

    private function failIfDown(): void
    {
        if (app()->isProduction()) {
            throw new LogicException('L\'agrégateur « fake » est interdit en production : réglez PAYMENT_DRIVER.');
        }
        if (self::$down) {
            throw new GatewayUnavailable('Agrégateur simulé en panne.');
        }
    }
}
