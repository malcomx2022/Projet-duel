<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Alerte automatique sur un duel fini (App\Services\AntiCheat). Règles : loop (comptes en boucle),
 * fast_answers (réponses trop rapides). Décisions : pending, cancelled (duel annulé), cleared (classé normal).
 */
class CheatFlag extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['detail' => 'array'];
    }
}
