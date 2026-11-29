<?php

namespace App\Http\Resources;

use App\Models\Question;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une question livrée en marque blanche, bonne réponse comprise. Ne sert qu'à GET /partner/questions,
 * fermé par défaut : jamais sur une route du jeu.
 *
 * @mixin Question
 */
class PartnerQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $text = $this->translations->firstWhere('locale', app()->getLocale()) ?? $this->translations->firstWhere('locale', 'fr');

        return [
            'id' => $this->id,
            'theme' => $this->theme,
            'difficulty' => $this->difficulty,
            'prompt' => (string) $text?->prompt,
            'answers' => $text?->answers ?? [],
            'correct_index' => $this->correct_index,
            'explanation' => $text?->explanation,
            'source' => $this->source,
        ];
    }
}
