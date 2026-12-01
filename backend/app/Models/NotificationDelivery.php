<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un envoi d'une campagne à un joueur (écrit par App\Services\Notifications, sans passer par ce modèle).
 * Ce modèle ne sert qu'à la purge : le plafond ne lit que les envois du jour.
 */
class NotificationDelivery extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Lu par « model:prune », planifié chaque nuit (routes/console.php). */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(config('duel.api_log_keep_days')));
    }
}
