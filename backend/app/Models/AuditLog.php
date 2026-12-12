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

    /**
     * Ajoute actor_name, et player_name : le pseudo actuel du joueur visé (sujet de la ligne, ou gagnant d'un lot).
     * Le journal ne s'efface pas, il ne garde donc pas le pseudo : un compte supprimé s'y lit « Ancien joueur ».
     * actor_id est un texte (entier ou ULID), d'où la conversion dans la jointure.
     */
    public function scopeWithActorName(Builder $query): void
    {
        $query
            ->leftJoin('admin_users', fn ($join) => $join
                ->whereRaw('CAST(admin_users.id AS VARCHAR) = audit_logs.actor_id')
                ->where('audit_logs.actor_type', 'admin_user'))
            ->leftJoin('players as audit_player', fn ($join) => $join->whereRaw(
                "audit_player.id = COALESCE(CASE WHEN audit_logs.subject_type = 'player' THEN audit_logs.subject_id END, audit_logs.after->>'winner_id')"
            ))
            ->select('audit_logs.*', 'admin_users.name as actor_name', 'audit_player.nickname as player_name');
    }

    /** Colonnes dont la valeur est un code traduit par admin.audit.values. */
    private const CODED = ['status', 'role', 'channel', 'target', 'type', 'tier', 'disabled_reason', 'state', 'rule', 'decision', 'service'];

    /** Résumé lisible : « colonne : avant → après », ou « colonne : valeur » à la création, en français. */
    public function summary(): string
    {
        $before = $this->before ?? [];
        $values = $this->after ?? $before;

        // Pseudo lu dans la table des joueurs (withActorName) : il remplace l'identifiant du gagnant, ou ouvre le résumé.
        if ($this->player_name !== null) {
            if (isset($values['winner_id'])) {
                $values['winner_id'] = $this->player_name;
            } else {
                $values = ['nickname' => $this->player_name] + $values;
            }
        }

        $show = fn (mixed $value, string $key): string => match (true) {
            is_bool($value) => $value ? 'oui' : 'non',
            is_string($value) && in_array($key, self::CODED, true) && trans()->has("admin.audit.values.{$value}") => __("admin.audit.values.{$value}"),
            is_scalar($value) => (string) $value,
            default => json_encode($value, JSON_UNESCAPED_UNICODE),
        };
        $label = fn (string $key): string => trans()->has("admin.audit.fields.{$key}") ? __("admin.audit.fields.{$key}") : $key;

        return collect($values)
            ->map(fn ($value, $key) => array_key_exists($key, $before) && $this->after !== null
                ? "{$label($key)} : {$show($before[$key], $key)} → {$show($value, $key)}"
                : "{$label($key)} : {$show($value, $key)}")
            ->implode(' · ');
    }
}
