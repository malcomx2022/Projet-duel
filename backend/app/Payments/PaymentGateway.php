<?php

namespace App\Payments;

use App\Models\Payment;

/** Agrégateur de paiement. Deux mises en œuvre : FakeGateway pour les tests, FedaPay pour le bac à sable et la production. */
interface PaymentGateway
{
    /** Nom du fournisseur, tel qu'il s'écrit dans payments.provider et dans /webhooks/payments/{provider}. */
    public function name(): string;

    /**
     * Ouvre une transaction chez l'agrégateur et renvoie sa référence et l'adresse de la page de paiement.
     *
     * @throws GatewayUnavailable
     */
    public function create(Payment $payment): GatewayTransaction;

    /**
     * Relit une transaction chez l'agrégateur : c'est cette lecture qui fait foi, jamais le corps d'un webhook.
     *
     * @throws TransactionNotFound L'agrégateur ne connaît pas cette transaction : définitif
     * @throws GatewayUnavailable
     */
    public function fetch(string $reference): GatewayTransaction;

    /** En-tête HTTP qui porte la signature d'un webhook. */
    public function signatureHeader(): string;

    /**
     * Vérifie la signature d'un webhook et renvoie la référence de la transaction concernée.
     *
     * @throws InvalidWebhookSignature
     */
    public function webhookReference(string $payload, ?string $signature): string;
}
