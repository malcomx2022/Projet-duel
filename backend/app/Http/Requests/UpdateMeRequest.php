<?php

namespace App\Http\Requests;

use App\Services\Settings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Le joueur ne change que sa ville et sa langue. Niveau, série, statut : jamais par ici. */
    public function rules(): array
    {
        return [
            'city' => ['sometimes', 'required', 'string', Rule::in(array_keys(config('duel.cities')))],
            'locale' => ['sometimes', 'required', 'string', Rule::in(app(Settings::class)->get('locales', config('duel.locales')))],
        ];
    }
}
