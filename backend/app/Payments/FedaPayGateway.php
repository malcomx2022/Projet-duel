<?php

namespace App\Payments;

use App\Models\Payment;
use FedaPay\Error\Base as FedaPayError;
use FedaPay\FedaPay;
use FedaPay\HttpClient\CurlClient;
use FedaPay\Transaction;
use FedaPay\Webhook;
use LogicException;
use Throwable;

/**
 * FedaPay, par sa bibliothèque officielle (fedapay/fedapay-php). Deux modes, par FEDAPAY_ENVIRONMENT :
 * « sandbox » (essais) et « live » (argent réel, une fois le compte marchand validé). La clé doit être celle du mode.
 *
 * Notre référence est l'identifiant numérique de la transaction FedaPay : c'est lui qui sert à la relire.
 */
class FedaPayGateway implements PaymentGateway
{
    /** Statuts de FedaPay (lus dans sa bibliothèque et sa documentation) ramenés aux quatre du projet. */
    private const STATUSES = [
        'pending' => Payment::PENDING,
        'approved' => Payment::SUCCEEDED,
        'transferred' => Payment::SUCCEEDED,
        // Remboursé en partie : le joueur a toujours payé. Le remboursement partiel se traite à la main.
        'approved_partially_refunded' => Payment::SUCCEEDED,
        'transferred_partially_refunded' => Payment::SUCCEEDED,
        'refunded' => Payment::REFUNDED,
        'declined' => Payment::FAILED,
        'canceled' => Payment::FAILED,
        'expired' => Payment::FAILED,
    ];

    /**
     * Ne refuse rien à la construction : la passerelle se construit aussi là où elle ne sert pas (Trails, à la
     * fin de chaque duel). Sans clé, c'est l'appel à FedaPay qui échoue, pas le duel (répétition du 4 décembre).
     */
    public function __construct(
        private readonly string $secretKey,
        private readonly string $webhookSecret,
        private readonly string $environment,
    ) {}

    /** Avant chaque appel à l'API de FedaPay. */
    private function configure(): void
    {
        // GatewayUnavailable et non LogicException : 502 propre pour le joueur, et payments:expire passe au suivant.
        if (! in_array($this->environment, ['sandbox', 'live'], true)) {
            throw new GatewayUnavailable('FedaPay : FEDAPAY_ENVIRONMENT doit valoir sandbox ou live.');
        }
        if ($this->secretKey === '') {
            throw new LogicException('FedaPay : FEDAPAY_SECRET_KEY manque dans l\'environnement du serveur.');
        }
        // Une clé d'essai en « live », ou l'inverse : refusée ici, avant tout appel. Le message ne contient jamais la clé.
        if (! str_starts_with($this->secretKey, "sk_{$this->environment}_")) {
            throw new GatewayUnavailable("FedaPay : la clé secrète n'est pas celle du mode « {$this->environment} » (sk_{$this->environment}_…).");
        }

        FedaPay::setApiKey($this->secretKey);
        FedaPay::setEnvironment($this->environment);
        // Par défaut la bibliothèque attend 80 s : un joueur n'attend pas si longtemps.
        CurlClient::instance()->setTimeout(15)->setConnectTimeout(5);
    }

    public function name(): string
    {
        return 'fedapay';
    }

    public function signatureHeader(): string
    {
        return 'X-FEDAPAY-SIGNATURE';
    }

    public function create(Payment $payment): GatewayTransaction
    {
        $this->configure();

        try {
            // Aucune donnée personnelle du joueur n'est envoyée : FedaPay demande lui-même le numéro ou la carte.
            $transaction = Transaction::create([
                'description' => "Duel Bénin : {$payment->product}",
                'amount' => $payment->amount,
                'currency' => ['iso' => $payment->currency],
                'callback_url' => rtrim(config('duel.frontend_url'), '/')."/#/paiement/{$payment->id}", // adresses en #, comme la PWA
                'custom_metadata' => ['payment_id' => $payment->id],
            ]);
            $token = $transaction->generateToken();
        } catch (FedaPayError $e) {
            throw new GatewayUnavailable($e->getMessage(), 0, $e);
        }

        return new GatewayTransaction(
            (string) $transaction->id,
            self::status((string) $transaction->status),
            (string) $transaction->status,
            null,
            (string) $token->url,
        );
    }

    public function fetch(string $reference): GatewayTransaction
    {
        $this->configure();

        try {
            $transaction = Transaction::retrieve($reference);
        } catch (FedaPayError $e) {
            if ($e->getHttpStatus() === 404) {
                throw new TransactionNotFound($e->getMessage(), 0, $e);
            }

            throw new GatewayUnavailable($e->getMessage(), 0, $e);
        }

        return new GatewayTransaction(
            (string) $transaction->id,
            self::status((string) $transaction->status),
            (string) $transaction->status,
            $transaction->mode ? (string) $transaction->mode : null,
        );
    }

    public function webhookReference(string $payload, ?string $signature): string
    {
        // Sans secret, la signature se calculerait avec une clé vide que n'importe qui connaît.
        if ($this->webhookSecret === '' || $signature === null) {
            throw new InvalidWebhookSignature;
        }

        try {
            Webhook::constructEvent($payload, $signature, $this->webhookSecret);
        } catch (Throwable $e) {
            // Throwable : sur un en-tête malformé (« t », « t=1,s ») la bibliothèque lève une erreur PHP, pas son exception.
            throw new InvalidWebhookSignature($e->getMessage(), 0, $e);
        }

        // ponytail: forme du corps (name, entity.id) lue dans les exemples de FedaPay, sans schéma officiel ;
        // à confirmer au premier vrai webhook. Un événement qui ne concerne pas une transaction est ignoré.
        $event = json_decode($payload, true);

        return str_starts_with((string) ($event['name'] ?? ''), 'transaction.') ? (string) ($event['entity']['id'] ?? '') : '';
    }

    /** Un statut inconnu reste « en attente » : rien n'est livré, et il sera relu. */
    private static function status(string $providerStatus): string
    {
        return self::STATUSES[$providerStatus] ?? Payment::PENDING;
    }
}
