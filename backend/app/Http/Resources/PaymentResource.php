<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'product' => $this->product,
            // La page de paiement n'a plus de sens une fois le paiement terminé.
            'checkout_url' => $this->status === Payment::PENDING ? $this->checkout_url : null,
            // Faux pour un paiement réussi qui n'a rien livré (parcours déjà possédé) : il est à rembourser.
            'delivered' => $this->delivered_at !== null,
            'created_at' => $this->created_at->toIso8601ZuluString(),
        ];
    }
}
