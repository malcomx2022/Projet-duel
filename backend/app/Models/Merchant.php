<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Commerce partenaire : il affiche un QR que les joueurs scannent sur place. Créer, activer et remplacer
 * le jeton du QR passent par App\Services\Merchants. Le jeton ne sort pas du journal en clair (« *** »).
 */
class Merchant extends Model
{
    use Auditable;

    /** Formules de la démo et leur prix en FCFA, repris à la création ; le prix d'une fiche reste modifiable. */
    public const TIERS = ['partner' => 15000, 'featured' => 40000];

    protected $fillable = ['name', 'city', 'country', 'tier', 'price', 'currency', 'qr_code'];

    protected $hidden = ['qr_token'];

    protected function casts(): array
    {
        return ['price' => 'integer', 'activated_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** @return HasMany<MerchantScan, $this> */
    public function scans(): HasMany
    {
        return $this->hasMany(MerchantScan::class);
    }

    /** @return HasMany<Coupon, $this> */
    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function auditIdentity(): array
    {
        return ['name' => $this->name, 'qr_code' => $this->qr_code];
    }
}
