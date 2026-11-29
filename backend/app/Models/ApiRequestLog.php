<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un appel fait avec une clé d'API : écrit une fois, jamais modifié. Purgé après 90 jours. */
class ApiRequestLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['api_key_id', 'method', 'path', 'status_code', 'duration_ms', 'ip'];

    /** @return BelongsTo<ApiKey, $this> */
    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class);
    }
}
