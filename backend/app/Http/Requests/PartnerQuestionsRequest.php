<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PartnerQuestionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'theme' => ['required', 'string', Rule::in(config('duel.themes'))],
            // Le curseur est l'identifiant de la dernière question de la page précédente.
            'cursor' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
