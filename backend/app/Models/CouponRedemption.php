<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * L'utilisation d'un coupon par un joueur : écrite une fois, jamais modifiée. Le numéro n'y figure pas,
 * seulement son empreinte, qui tient la règle « un usage par numéro ».
 */
class CouponRedemption extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['coupon_id', 'player_id', 'phone_hash', 'control_code'];

    protected $hidden = ['phone_hash'];

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }
}
