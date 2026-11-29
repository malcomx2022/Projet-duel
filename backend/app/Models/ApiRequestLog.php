<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un appel fait avec une clé d'API : écrit une fois, jamais modifié. Purgé après 90 jours. */
class ApiRequestLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Lu par « model:prune », planifié chaque nuit (routes/console.php). */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(config('duel.api_log_keep_days')));
    }

    protected $fillable = ['api_key_id', 'method', 'path', 'status_code', 'duration_ms', 'ip'];

    /** @return BelongsTo<ApiKey, $this> */
    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class);
    }
}
