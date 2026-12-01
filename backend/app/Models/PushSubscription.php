<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * L'abonnement d'un appareil aux notifications du navigateur (lot 8, groupe J). Écrit par
 * App\Services\Notifications. Ni l'adresse ni les clés ne sortent : pas de journal, pas de réponse d'API.
 */
class PushSubscription extends Model
{
    protected $hidden = ['endpoint', 'p256dh', 'auth'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }
}
