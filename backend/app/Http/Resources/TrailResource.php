<?php

namespace App\Http\Resources;

use App\Models\Trail;
use App\Models\TrailPurchase;
use App\Models\TrailStep;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un parcours vu par un joueur. Attend la relation « ownedPurchase » (App\Services\Trails).
 * Le code QR et la réponse d'une étape ne sont jamais rendus.
 *
 * @mixin Trail
 */
class TrailResource extends JsonResource
{
    /** Pays dont la monnaie est le franc CFA de l'UEMOA (XOF) : le prix en euros ne leur est pas montré. */
    private const XOF_COUNTRIES = ['BJ', 'BF', 'CI', 'GW', 'ML', 'NE', 'SN', 'TG'];

    public function toArray(Request $request): array
    {
        $player = $request->user();
        $text = $this->text($player->locale);
        /** @var TrailPurchase|null $purchase */
        $purchase = $this->ownedPurchase;

        return [
            'id' => $this->id,
            'name' => (string) $text?->name,
            'type' => $this->type,
            'summary' => $text?->summary,
            'icon' => $this->icon,
            'steps_count' => $this->steps_count,
            // Ce qui sera encaissé.
            'price' => ['amount' => $this->price_xof, 'currency' => 'XOF'],
            // À titre indicatif, hors zone CFA : aucun paiement ne part en euros.
            'display_price' => $this->price_eur !== null && ! in_array($player->country, self::XOF_COUNTRIES, true)
                ? ['amount' => $this->price_eur, 'currency' => 'EUR'] : null,
            'purchase' => $purchase ? [
                'id' => $purchase->id,
                'status' => $purchase->status,
                'steps_done' => $purchase->steps_done,
                'gift_from' => $purchase->isGift() ? $purchase->buyer?->nickname : null,
            ] : null,
            'steps' => $this->when($this->relationLoaded('steps'), fn () => $this->steps
                ->map(fn (TrailStep $step) => $this->step($step, $purchase, $player->locale))->all()),
        ];
    }

    private function step(TrailStep $step, ?TrailPurchase $purchase, string $locale): array
    {
        $done = $purchase?->steps_done ?? 0;
        $status = match (true) {
            $step->position <= $done => 'done',
            $purchase?->status === TrailPurchase::ACTIVE && $step->position === $done + 1 => 'current',
            default => 'locked',
        };
        $text = $step->text($locale);

        return [
            'position' => $step->position,
            'title' => (string) $text?->title,
            'status' => $status,
            // Le contenu payé : seulement les étapes faites et l'étape en cours.
            'story' => $status === 'locked' ? null : $text?->story,
            'riddle' => $status === 'locked' ? null : $text?->riddle,
        ];
    }
}
