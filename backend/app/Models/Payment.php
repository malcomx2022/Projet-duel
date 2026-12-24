<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paiement d'un joueur auprès de l'agrégateur. Le montant vient du catalogue du serveur, jamais du client.
 * Chaque changement est écrit au journal (Auditable), y compris ceux qui viennent de l'agrégateur.
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use Auditable, HasFactory, HasUlids;

    public const PENDING = 'pending';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public const REFUNDED = 'refunded';

    protected $fillable = ['player_id', 'product', 'amount', 'currency', 'country', 'provider', 'idempotency_key'];

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class)->withTrashed();
    }

    /**
     * Encaissés sans rien livrer : à rembourser.
     *
     * @param  Builder<Payment>  $query
     */
    #[Scope]
    protected function undelivered(Builder $query): void
    {
        $query->where('status', self::SUCCEEDED)->whereNull('delivered_at');
    }

    public function auditIdentity(): array
    {
        return ['provider_reference' => $this->provider_reference];
    }

    /** Une simple revérification sans changement de statut n'a rien à faire au journal. */
    public function auditIgnored(): array
    {
        return ['created_at', 'updated_at', 'last_checked_at', 'checkout_url'];
    }

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'delivered_at' => 'datetime',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
            'refund_requested_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }
}
