<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un envoi d'un événement à un webhook, et où en sont ses tentatives. Purgé après 90 jours ; hors du journal. */
class WebhookDelivery extends Model
{
    use HasUlids;

    protected $fillable = ['webhook_id', 'event', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'attempt' => 'integer', 'delivered_at' => 'datetime', 'next_attempt_at' => 'datetime'];
    }

    /** @return BelongsTo<Webhook, $this> */
    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }
}
