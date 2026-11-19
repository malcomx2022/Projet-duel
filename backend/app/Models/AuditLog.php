<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Ligne du journal d'audit : créée une fois, jamais modifiée ni supprimée (la base le refuse aussi). */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }

    /** Ajoute actor_name. actor_id est un texte (entier ou ULID), d'où la conversion dans la jointure. */
    public function scopeWithActorName(Builder $query): void
    {
        $query
            ->leftJoin('admin_users', fn ($join) => $join
                ->whereRaw('CAST(admin_users.id AS VARCHAR) = audit_logs.actor_id')
                ->where('audit_logs.actor_type', 'admin_user'))
            ->select('audit_logs.*', 'admin_users.name as actor_name');
    }

    /** Résumé lisible : « clé : avant → après », ou « clé : valeur » à la création. */
    public function summary(): string
    {
        $before = $this->before ?? [];
        $show = fn (mixed $value): string => match (true) {
            is_bool($value) => $value ? 'oui' : 'non',
            is_scalar($value) => (string) $value,
            default => json_encode($value, JSON_UNESCAPED_UNICODE),
        };

        return collect($this->after ?? $before)
            ->map(fn ($value, $key) => array_key_exists($key, $before) && $this->after !== null
                ? "{$key} : {$show($before[$key])} → {$show($value)}"
                : "{$key} : {$show($value)}")
            ->implode(' · ');
    }
}
