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
            'position' => ['required', 'integer', 'min:1'],
            // Nul : le client a constaté le temps écoulé. Le temps lui-même n'est jamais lu dans la requête.
            'answer_index' => ['present', 'nullable', 'integer', 'between:0,3'],
        ];
    }
}
