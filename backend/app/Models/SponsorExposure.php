<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un affichage du logo d'un sponsor à un joueur (écrit par App\Services\SponsorExposure, sans passer par ce modèle).
 * Ce modèle ne sert qu'à la purge : une fois le bilan figé, le détail par joueur n'a plus d'usage.
 */
class SponsorExposure extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Lu par « model:prune », planifié chaque nuit (routes/console.php) : 90 jours après le gel du bilan. */
    public function prunable(): Builder
    {
        return static::whereIn('sponsor_id', SponsorReport::select('sponsor_id')
            ->where('frozen_at', '<', now()->subDays(config('duel.api_log_keep_days'))));
    }
}
