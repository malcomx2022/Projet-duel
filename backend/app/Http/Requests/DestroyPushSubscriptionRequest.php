<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DestroyPushSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // seul l'abonnement du joueur connecté est retiré (Notifications::unsubscribeDevice)
    }

    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string', 'max:1000'],
        ];
    }
}
