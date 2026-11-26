<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RequestPhoneCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // tout joueur connecté peut vérifier son téléphone
    }

    public function rules(): array
    {
        // La validité du numéro lui-même se juge dans PhoneVerification, d'après le pays du joueur.
        return ['phone' => ['required', 'string', 'max:30']];
    }
}
