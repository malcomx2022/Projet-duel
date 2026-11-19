<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDuelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // tout joueur actif peut lancer un duel ; les limites sont dans Matchmaker
    }

    public function rules(): array
    {
        return [
            // Défi par lien : identifiant du duel, puis le côté du joueur qui défie (a ou b).
            'challenge' => ['sometimes', 'string', 'regex:/^[0-9A-HJKMNP-TV-Z]{26}-[ab]$/i'],
        ];
    }
}
