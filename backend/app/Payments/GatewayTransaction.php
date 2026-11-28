<?php

namespace App\Payments;

/** Ce que l'agrégateur dit d'une transaction, ramené aux quatre statuts du projet. */
final readonly class GatewayTransaction
{
    /**
     * @param  string  $status  pending, succeeded, failed ou refunded (constantes de App\Models\Payment)
     * @param  string  $providerStatus  Statut exact de l'agrégateur, gardé pour le dépannage
     */
    public function __construct(
        public string $reference,
        public string $status,
        public string $providerStatus,
        public ?string $method = null,
        public ?string $checkoutUrl = null,
    ) {}
}
