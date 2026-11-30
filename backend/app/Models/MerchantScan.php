<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** Le passage d'un joueur chez un commerçant : un par joueur, par commerce et par jour. Purgé après 90 jours. */
class MerchantScan extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $fillable = ['merchant_id', 'player_id', 'scanned_on'];

    /** Lu par « model:prune », planifié chaque nuit (routes/console.php). */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(config('duel.api_log_keep_days')));
    }
}
