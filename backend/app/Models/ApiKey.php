<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\ApiKeyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Clé d'API d'un partenaire. La clé complète n'est jamais stockée : seuls son préfixe et son empreinte
 * SHA-256 le sont. Créer, révoquer et régénérer passent par App\Services\ApiKeys.
 */
class ApiKey extends Model
{
    /** @use HasFactory<ApiKeyFactory> */
    use Auditable, HasFactory;

    /** Les cinq portées de la spécification. */
    public const SCOPES = ['leaderboards:read', 'reports:read', 'questions:read', 'trails:read', 'webhooks:manage'];

    public const CLIENTS = ['partner', 'sponsor', 'internal'];

    protected $fillable = ['name', 'client', 'scopes', 'quota_per_minute', 'sponsor_id'];

    /** L'empreinte ne sort ni des réponses ni du journal (« *** »). */
    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'quota_per_minute' => 'integer', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function allows(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    /**
     * Le sponsor dont cette clé lit le bilan (portée reports:read). Sans sponsor, elle n'en lit aucun.
     *
     * @return BelongsTo<Sponsor, $this>
     */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    /** @return HasMany<Webhook, $this> */
    public function webhooks(): HasMany
    {
        return $this->hasMany(Webhook::class);
    }

    public function auditIdentity(): array
    {
        return ['prefix' => $this->prefix];
    }

    /** Le dernier usage change à chaque minute d'appels : il n'a rien à faire au journal. */
    public function auditIgnored(): array
    {
        return ['created_at', 'updated_at', 'last_used_at'];
    }
}
