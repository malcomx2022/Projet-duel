<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTrailPurchaseRequest extends FormRequest
{
    /** L'en-tête Idempotency-Key se valide comme un champ, comme pour POST /payments. */
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            // Ni prix ni parcours dans le corps : le parcours vient de l'adresse, le prix du serveur.
            'beneficiary' => ['nullable', 'string', 'max:30'], // numéro ou pseudo du proche ; absent : pour soi
            'idempotency_key' => ['required', 'string', 'max:255'],
        ];
    }
}
