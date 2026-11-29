<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\TrailPurchaseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Achat d'un parcours : l'acheteur paie, le bénéficiaire joue (le même joueur, sauf cadeau).
 * Le statut ne change que par le paiement (App\Services\Payments) et par la validation des étapes.
 */
class TrailPurchase extends Model
{
    /** @use HasFactory<TrailPurchaseFactory> */
    use Auditable, HasFactory, HasUlids;

    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const COMPLETED = 'completed';

    public const REVOKED = 'revoked';

    /** Statuts où le bénéficiaire possède le parcours. */
    public const OWNED = [self::ACTIVE, self::COMPLETED];

    protected $fillable = ['trail_id', 'buyer_id', 'beneficiary_id', 'payment_id'];

    protected function casts(): array
    {
        return [
            'steps_done' => 'integer',
            'creator_share_percent' => 'integer',
            'creator_amount' => 'integer',
            'activated_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function isGift(): bool
    {
        return $this->buyer_id !== $this->beneficiary_id;
    }

    /** @return BelongsTo<Trail, $this> */
    public function trail(): BelongsTo
    {
        return $this->belongsTo(Trail::class)->withTrashed();
    }

    /** @return BelongsTo<Player, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'buyer_id')->withTrashed();
    }

    /** @return BelongsTo<Player, $this> */
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'beneficiary_id')->withTrashed();
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function auditIdentity(): array
    {
        return ['trail_id' => $this->trail_id];
    }
}
