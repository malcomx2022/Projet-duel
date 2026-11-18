<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePlayerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // création d'un joueur invité : ouverte, limitée par adresse IP
    }

    public function rules(): array
    {
        return [
            // Lettres, chiffres, espace, point, tiret, souligné : rien qui puisse porter du balisage
            'nickname' => ['required', 'string', 'min:3', 'max:20', 'regex:/^[\pL\pN _.\-]+$/u'],
            'city' => ['required', 'string', Rule::in(array_keys(config('duel.cities')))],
            'locale' => ['sometimes', 'string', Rule::in(config('duel.locales'))],
            'device_hash' => ['nullable', 'string', 'max:128'],
        ];
    }
}
