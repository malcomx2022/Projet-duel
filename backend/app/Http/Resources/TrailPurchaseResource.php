<?php

namespace App\Http\Resources;

use App\Models\TrailPurchase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** L'achat vu par l'acheteur, avec son paiement. @mixin TrailPurchase */
class TrailPurchaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'trail_id' => $this->trail_id,
            'gift' => $this->isGift(),
            // Rendu seulement une fois l'achat ouvert : chercher un joueur ne dit rien avant.
            'beneficiary' => $this->isGift() ? $this->beneficiary->nickname : null,
            'payment' => (new PaymentResource($this->payment))->resolve($request),
        ];
    }
}
