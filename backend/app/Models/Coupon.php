<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Coupon d'un commerçant : une remise, un plafond d'utilisations, une date d'expiration.
 * Créer et modifier passent par App\Services\Coupons, qui tient aussi le texte de la remise et l'utilisation.
 */
class Coupon extends Model
{
    use Auditable;

    protected $fillable = ['code', 'merchant_id', 'max_uses', 'expires_on', 'status'];

    protected function casts(): array
    {
        return ['max_uses' => 'integer', 'uses_count' => 'integer', 'expires_on' => 'date:Y-m-d'];
    }

    /** Le dernier jour d'utilisation est passé, à l'heure de Cotonou. */
    public function isExpired(): bool
    {
        return $this->expires_on->toDateString() < now(config('duel.timezone'))->toDateString();
    }

    /** Statut affiché : « Expiré » se déduit de la date, « Épuisé » du plafond atteint ; ni l'un ni l'autre n'est enregistré. */
    public function state(): string
    {
        return match (true) {
            $this->isExpired() => 'expired',
            $this->status === 'active' && $this->uses_count >= $this->max_uses => 'exhausted',
            default => $this->status,
        };
    }

    /** Le texte de la remise dans la langue demandée, à défaut en français. */
    public function discountIn(string $locale): ?string
    {
        return ($this->translations->firstWhere('locale', $locale) ?? $this->translations->firstWhere('locale', 'fr'))?->discount;
    }

    /** @return BelongsTo<Merchant, $this> */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /** @return HasMany<CouponTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(CouponTranslation::class);
    }

    /** @return HasOne<CouponTranslation, $this> */
    public function fr(): HasOne
    {
        return $this->hasOne(CouponTranslation::class)->where('locale', 'fr');
    }

    /** @return HasMany<CouponRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    public function auditIdentity(): array
    {
        return ['code' => $this->code];
    }

    /** Le compteur bouge à chaque utilisation d'un joueur : seuls les gestes de l'équipe vont au journal. */
    public function auditIgnored(): array
    {
        return ['created_at', 'updated_at', 'uses_count'];
    }
}
