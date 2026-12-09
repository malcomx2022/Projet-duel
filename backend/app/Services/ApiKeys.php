<?php

namespace App\Services;

use App\Models\ApiKey;
use Illuminate\Support\Str;

/**
 * Clés d'API des partenaires : création, révocation, régénération, reconnaissance d'une clé présentée.
 * La clé complète n'existe qu'au retour de create() et de regenerate() : seuls son préfixe et son
 * empreinte SHA-256 sont stockés.
 */
class ApiKeys
{
    public const PREFIX = 'db_live_';

    /** Longueur de la partie stockée en clair : « db_live_ » et quatre caractères. */
    private const PREFIX_LENGTH = 12;

    /**
     * @param  array{name: string, client?: string, scopes?: list<string>, quota_per_minute?: int}  $attributes
     * @return array{0: ApiKey, 1: string} la clé enregistrée, et sa valeur complète à montrer une seule fois
     */
    public function create(array $attributes): array
    {
        // Une portée inconnue ne s'enregistre pas : elle n'ouvrirait rien, mais tromperait à la lecture.
        $attributes['scopes'] = array_values(array_intersect(ApiKey::SCOPES, $attributes['scopes'] ?? []));

        $key = new ApiKey($attributes);
        $key->created_by = auth('admin')->id();

        return [$key, $this->issue($key)];
    }

    /** Remplace la valeur de la clé : l'ancienne cesse de marcher aussitôt. Une clé révoquée le reste. */
    public function regenerate(ApiKey $key): string
    {
        $key->forceFill(['last_used_at' => null]); // la nouvelle valeur n'a encore servi à rien : « Jamais », comme la démo

        return $this->issue($key);
    }

    public function revoke(ApiKey $key): void
    {
        if (! $key->isRevoked()) {
            $key->forceFill(['revoked_at' => now()])->save();

            // Ses webhooks s'arrêtent avec elle : un partenaire parti ne reçoit plus rien. Un par un, pour le journal.
            $key->webhooks()->where('enabled', true)->get()
                ->each(fn ($webhook) => $webhook->forceFill(['enabled' => false, 'disabled_reason' => 'key_revoked'])->save());
        }
    }

    /** La clé active qui correspond à la valeur présentée, ou rien. */
    public function find(?string $plain): ?ApiKey
    {
        if (! $plain || ! str_starts_with($plain, self::PREFIX)) {
            return null;
        }

        $key = ApiKey::where('prefix', substr($plain, 0, self::PREFIX_LENGTH))->first();

        // Comparaison à temps constant : le temps de réponse ne dit rien de l'empreinte.
        return $key && ! $key->isRevoked() && hash_equals($key->key_hash, hash('sha256', $plain)) ? $key : null;
    }

    private function issue(ApiKey $key): string
    {
        do {
            $prefix = self::PREFIX.Str::lower(Str::random(4));
        } while (ApiKey::where('prefix', $prefix)->exists());

        $plain = $prefix.Str::random(40);
        $key->forceFill(['prefix' => $prefix, 'key_hash' => hash('sha256', $plain)])->save();

        return $plain;
    }
}
