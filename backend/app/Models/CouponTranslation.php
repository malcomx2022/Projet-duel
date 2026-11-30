<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Le texte de la remise d'un coupon dans une langue. */
class CouponTranslation extends Model
{
    use Auditable;

    protected $fillable = ['coupon_id', 'locale', 'discount'];

    public function auditIdentity(): array
    {
        return ['coupon_id' => $this->coupon_id, 'locale' => $this->locale];
    }
}
