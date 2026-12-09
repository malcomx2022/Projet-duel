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

    /** Colonnes dont la valeur est un code traduit par admin.audit.values. */
    private const CODED = ['status', 'role', 'channel', 'target', 'type', 'tier', 'disabled_reason'];

    /** Résumé lisible : « colonne : avant → après », ou « colonne : valeur » à la création, en français. */
    public function summary(): string
    {
        $before = $this->before ?? [];
        $show = fn (mixed $value, string $key): string => match (true) {
            is_bool($value) => $value ? 'oui' : 'non',
            is_string($value) && in_array($key, self::CODED, true) && trans()->has("admin.audit.values.{$value}") => __("admin.audit.values.{$value}"),
            is_scalar($value) => (string) $value,
            default => json_encode($value, JSON_UNESCAPED_UNICODE),
        };
        $label = fn (string $key): string => trans()->has("admin.audit.fields.{$key}") ? __("admin.audit.fields.{$key}") : $key;

        return collect($this->after ?? $before)
            ->map(fn ($value, $key) => array_key_exists($key, $before) && $this->after !== null
                ? "{$label($key)} : {$show($before[$key], $key)} → {$show($value, $key)}"
                : "{$label($key)} : {$show($value, $key)}")
            ->implode(' · ');
    }
}
