<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CompleteTrailStepRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // L'un ou l'autre, selon le parcours : le code QR sur place, la réponse à l'énigme à distance.
            'code' => ['nullable', 'string', 'max:100'],
            'answer' => ['nullable', 'string', 'max:200'],
        ];
    }
}
