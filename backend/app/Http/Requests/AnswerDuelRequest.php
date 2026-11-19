<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AnswerDuelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('play', $this->route('duel'));
    }

    public function rules(): array
    {
        return [
            // Bornée : la colonne est un petit entier, et aucun duel n'a cent questions.
            'position' => ['required', 'integer', 'between:1,100'],
            // Nul : le client a constaté le temps écoulé. Le temps lui-même n'est jamais lu dans la requête.
            'answer_index' => ['present', 'nullable', 'integer', 'between:0,3'],
        ];
    }
}
