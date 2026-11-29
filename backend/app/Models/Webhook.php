<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\WebhookFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Webhook sortant : une adresse d'un partenaire et les événements qu'elle reçoit. Le secret de signature
 * est chiffré en base et ne sort ni des réponses ni du journal.
 */
class Webhook extends Model
{
    /** @use HasFactory<WebhookFactory> */
    use Auditable, HasFactory;

    /** Les huit événements de docs/contexte-projet.md. */
    public const EVENTS = [
        'duel.completed', 'season.closed', 'payment.succeeded', 'payment.refunded',
        'trail.purchased', 'trail.completed', 'reward.assigned', 'question.published',
    ];

    protected $fillable = ['url', 'events', 'enabled', 'api_key_id'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['events' => 'array', 'secret' => 'encrypted', 'enabled' => 'boolean', 'last_delivery_at' => 'datetime'];
    }

    /** @return BelongsTo<ApiKey, $this> */
    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class);
    }

    /** @return HasMany<WebhookDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function auditIdentity(): array
    {
        return ['url' => $this->url];
    }

    /** Les compteurs d'envoi bougent à chaque événement : seuls les gestes de l'équipe vont au journal. */
    public function auditIgnored(): array
    {
        return ['created_at', 'updated_at', 'consecutive_failures', 'last_delivery_at'];
    }
}
