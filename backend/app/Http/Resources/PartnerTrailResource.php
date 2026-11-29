<?php

namespace App\Http\Resources;

use App\Models\Trail;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un parcours vu par un partenaire : ce que montre la vitrine. Ni étapes, ni récit, ni code, ni créateur.
 *
 * @mixin Trail
 */
class PartnerTrailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $text = $this->text(app()->getLocale());

        return [
            'id' => $this->id,
            'name' => (string) $text?->name,
            'type' => $this->type,
            'summary' => $text?->summary,
            'steps_count' => $this->steps_count,
            'price' => ['amount' => $this->price_xof, 'currency' => 'XOF'],
            'price_eur' => $this->price_eur !== null ? ['amount' => $this->price_eur, 'currency' => 'EUR'] : null,
        ];
    }
}
