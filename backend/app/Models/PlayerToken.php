<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Jeton d'un joueur. Sanctum réécrit « last_used_at » à chaque requête authentifiée : une écriture en base
 * par requête du jeu, pour une date que rien ne lit à la seconde près (test de charge du lot 4).
 * Ici, elle n'est réécrite qu'au plus toutes les cinq minutes.
 */
class PlayerToken extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    public function save(array $options = []): bool
    {
        $last = $this->getOriginal('last_used_at');

        if ($this->exists
            && array_keys($this->getDirty()) === ['last_used_at']
            && $last instanceof CarbonInterface
            && $last->greaterThan(now()->subMinutes(5))) {
            $this->discardChanges();

            return true;
        }

        return parent::save($options);
    }
}
