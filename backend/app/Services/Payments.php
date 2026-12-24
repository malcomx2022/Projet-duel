<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Payment;
use App\Models\Player;
use App\Payments\Catalog;
use App\Payments\GatewayUnavailable;
use App\Payments\PaymentGateway;
use App\Payments\TransactionNotFound;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Les paiements : création idempotente, et mise à jour d'après ce que dit l'agrégateur. */
class Payments
{
    /** Un paiement en attente n'est pas relu chez l'agrégateur plus souvent que cela. */
    public const RECHECK_SECONDS = 10;

    public function __construct(private PaymentGateway $gateway) {}

    /**
     * Ouvre un paiement, ou rend celui que la même clé d'idempotence a déjà ouvert (double clic).
     *
     * @return array{0: Payment, 1: bool} Le paiement, et vrai s'il vient d'être créé
     *
     * @throws ConflictHttpException La clé a déjà servi pour un autre article
     * @throws GatewayUnavailable Rien n'est alors enregistré
     */
    public function start(Player $player, string $product, string $idempotencyKey): array
    {
        $item = Catalog::find($product);

        return DB::transaction(function () use ($player, $product, $idempotencyKey, $item) {
            // ponytail: le verrou est tenu pendant les deux appels à l'agrégateur (30 s au plus). Il ne fait attendre
            // que le double clic du même joueur ; passer à une file si un jour il gêne.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["payment:{$player->id}:{$idempotencyKey}"]);

            $existing = Payment::where('player_id', $player->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ($existing->product !== $product) {
                    throw new ConflictHttpException;
                }

                return [$existing, false];
            }

            // Validé par la requête, mais un parcours peut être dépublié entre-temps : 404, pas une erreur 500.
            $item ?? throw new NotFoundHttpException;

            // Le montant vient du catalogue, jamais de la requête.
            $payment = new Payment([
                'player_id' => $player->id,
                'product' => $product,
                'amount' => $item['amount'],
                'currency' => $item['currency'],
                'country' => $player->country,
                'provider' => $this->gateway->name(),
                'idempotency_key' => $idempotencyKey,
            ]);
            $payment->id = $payment->newUniqueId();

            // La ligne n'est écrite qu'une fois la transaction ouverte chez l'agrégateur.
            $transaction = $this->gateway->create($payment);
            $payment->forceFill([
                'status' => Payment::PENDING,
                'provider_reference' => $transaction->reference,
                'provider_status' => $transaction->providerStatus,
                'checkout_url' => $transaction->checkoutUrl,
            ])->save();

            return [$payment, true];
        });
    }

    /**
     * Relit le paiement chez l'agrégateur et applique ce qu'il dit : seul chemin par lequel un statut change.
     * La livraison a lieu au passage vers « réussi », le retrait au passage vers « remboursé ».
     *
     * @throws GatewayUnavailable
     */
    public function sync(Payment $payment): Payment
    {
        if ($payment->provider_reference === null || $payment->provider !== $this->gateway->name()) {
            return $payment;
        }

        $transaction = $this->gateway->fetch($payment->provider_reference);

        return DB::transaction(function () use ($payment, $transaction) {
            // Verrou sur la ligne : deux lectures simultanées ne livrent qu'une fois.
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            $from = $payment->status;
            $to = $transaction->status;

            $payment->forceFill([
                'last_checked_at' => now(),
                'provider_status' => $transaction->providerStatus,
                'method' => $transaction->method ?? $payment->method,
            ]);

            match (true) {
                $to === $from, $to === Payment::PENDING => null,
                // Y compris après un « échoué » pour expiration : l'argent encaissé prime.
                $to === Payment::SUCCEEDED && $from !== Payment::REFUNDED => $payment->forceFill([
                    'status' => Payment::SUCCEEDED,
                    'paid_at' => now(),
                    'delivered_at' => now(), // l'article d'essai n'a rien d'autre à livrer ; un parcours se livre plus bas
                    'failure_reason' => null,
                ]),
                $to === Payment::FAILED && $from === Payment::PENDING => $payment->forceFill([
                    'status' => Payment::FAILED,
                    'failure_reason' => $transaction->providerStatus,
                ]),
                $to === Payment::REFUNDED => $payment->forceFill([
                    'status' => Payment::REFUNDED,
                    'refunded_at' => now(),
                    'delivered_at' => null, // ce qui a été livré est retiré
                ]),
                // Un paiement réussi ou remboursé ne redescend jamais sur la foi d'une lecture.
                default => Log::warning('Paiement : statut de l\'agrégateur ignoré', ['payment' => $payment->id, 'from' => $from, 'to' => $to]),
            };

            // Parcours (lot 6) : livré au passage à « réussi », retiré au passage à « remboursé ».
            if ($payment->isDirty('status')) {
                $trails = app(Trails::class);
                if ($payment->status === Payment::SUCCEEDED && ! $trails->deliver($payment)) {
                    $payment->delivered_at = null; // encaissé sans rien livrer : à rembourser
                    // Une erreur, pas un avertissement : elle part à l'équipe (canal « team »). L'identifiant est au début du
                    // message : deux paiements à rembourser dans les mêmes dix minutes donnent deux alertes. Après validation :
                    // une transaction défaite n'alerte pas.
                    DB::afterCommit(fn () => Log::error("Paiement {$payment->id} encaissé sans rien livrer : à rembourser", [
                        'product' => $payment->product, 'amount' => $payment->amount, 'currency' => $payment->currency,
                    ]));
                }
                if ($payment->status === Payment::REFUNDED) {
                    $trails->revoke($payment);
                }
                // « Réussi, non livré » (à rembourser) n'est pas annoncé aux partenaires comme une vente.
                if ($payment->status === Payment::REFUNDED || ($payment->status === Payment::SUCCEEDED && $payment->delivered_at !== null)) {
                    app(Webhooks::class)->dispatch($payment->status === Payment::SUCCEEDED ? 'payment.succeeded' : 'payment.refunded', [
                        'id' => $payment->id, 'product' => $payment->product, 'amount' => $payment->amount, 'currency' => $payment->currency,
                    ]);
                }
            }

            $payment->save();

            return $payment;
        });
    }

    /**
     * Abandonne un paiement resté en attente trop longtemps, après une dernière lecture chez l'agrégateur.
     * S'il a été réglé entre-temps, il est livré au lieu d'être abandonné.
     *
     * @throws GatewayUnavailable Le paiement reste alors en attente
     */
    public function expire(Payment $payment): Payment
    {
        $reason = 'expired';
        try {
            $payment = $this->sync($payment);
        } catch (TransactionNotFound) {
            // Définitif : sans cela le paiement resterait en attente pour toujours.
            $reason = 'not_found';
        }

        return DB::transaction(function () use ($payment, $reason) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === Payment::PENDING) {
                $payment->forceFill(['status' => Payment::FAILED, 'failure_reason' => $reason])->save();
            }

            return $payment;
        });
    }

    /**
     * Le support propose un remboursement : un motif et une marque sur la ligne. L'argent ne bouge pas.
     * Le droit se décide dans PaymentPolicy.
     *
     * @throws DomainException Le paiement n'est plus « réussi », ou la proposition existe déjà
     */
    public function requestRefund(Payment $payment, AdminUser $by, string $reason): Payment
    {
        return DB::transaction(function () use ($payment, $by, $reason) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status !== Payment::SUCCEEDED || $payment->refund_requested_at !== null) {
                throw new DomainException(__('admin.payments.not_refundable'));
            }

            $payment->forceFill(['refund_requested_at' => now(), 'refund_requested_by' => $by->id, 'refund_reason' => $reason])->save();

            return $payment;
        });
    }

    /**
     * Enregistre un remboursement déjà fait dans le tableau de bord de l'agrégateur (FedaPay n'a pas d'API pour
     * rembourser). Rien n'est cru sur parole : l'agrégateur est relu, et c'est sync() qui retire la livraison.
     *
     * @throws DomainException L'agrégateur ne confirme pas, ou ne répond pas
     */
    public function refund(Payment $payment, AdminUser $by): Payment
    {
        if ($payment->status !== Payment::SUCCEEDED) {
            throw new DomainException(__('admin.payments.not_refundable'));
        }

        try {
            $payment = $this->sync($payment);
        } catch (GatewayUnavailable) {
            throw new DomainException(__('admin.payments.provider_down'));
        }
        if ($payment->status !== Payment::REFUNDED) {
            throw new DomainException(__('admin.payments.refund_not_confirmed'));
        }

        $payment->forceFill(['refunded_by' => $by->id])->save();

        return $payment;
    }

    /**
     * Relit un paiement en attente, sans marteler l'agrégateur ni échouer s'il est en panne. De même un paiement
     * abandonné pour délai dépassé : le joueur a pu le régler depuis, et le webhook se perdre.
     */
    public function refresh(Payment $payment): Payment
    {
        $open = $payment->status === Payment::PENDING || ($payment->status === Payment::FAILED && $payment->failure_reason === 'expired');
        if (! $open || $payment->last_checked_at?->gt(now()->subSeconds(self::RECHECK_SECONDS))) {
            return $payment;
        }

        try {
            return $this->sync($payment);
        } catch (GatewayUnavailable) {
            return $payment;
        }
    }
}
