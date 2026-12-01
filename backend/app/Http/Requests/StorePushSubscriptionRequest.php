<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StorePushSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // tout joueur connecté abonne son appareil
    }

    public function rules(): array
    {
        return [
            // Le serveur fera une requête vers cette adresse : https, sans port ni identifiants, et seulement
            // vers un service de push connu (config/push.php).
            'endpoint' => ['required', 'string', 'max:1000', function (string $attribute, mixed $value, Closure $fail): void {
                $known = preg_match('#^https://([a-z0-9.-]+)/[A-Za-z0-9\-._~:/?\#\[\]@!$&\'()*+,;=%]*$#i', (string) $value, $url)
                    && Str::is(config('push.hosts'), strtolower($url[1]));

                if (! $known) {
                    $fail(__('validation.url'));
                }
            }],
            // Base64url sans remplissage, comme les rend le navigateur : une clé P-256 de 65 octets, un secret de 16.
            'keys.p256dh' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{87}$/'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/'],
        ];
    }
}
