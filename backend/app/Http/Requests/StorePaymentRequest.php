<?php

namespace App\Http\Requests;

use App\Payments\Catalog;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StorePaymentRequest extends FormRequest
{
    /** L'en-tête Idempotency-Key se valide comme un champ : absent, la réponse est un 422 qui le nomme. */
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            // Seul le code de l'article est lu : le montant vient du catalogue du serveur.
            // Un parcours ne se paie que par POST /trails/{trail}/purchases : ici, le paiement n'aurait pas d'achat.
            'product' => ['bail', 'required', 'string', 'not_regex:/^trail:/', function (string $attribute, mixed $value, Closure $fail) {
                if (Catalog::find($value) === null) {
                    $fail(__('validation.exists', ['attribute' => $attribute]));
                }
            }],
            'idempotency_key' => ['required', 'string', 'max:255'],
        ];
    }
}
