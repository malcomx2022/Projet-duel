<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tournoi : une épreuve commune, gratuite, à heure fixe. Inscrire, ouvrir, jouer et clore passent par
 * App\Services\Tournaments. Le statut ne se change jamais ailleurs.
 */
class Tournament extends Model
{
    use Auditable;

    protected $fillable = ['name', 'season_id', 'country', 'sponsor_id', 'starts_at', 'ends_at'];

    /** La série ne sort pas du journal : elle dirait les questions de l'épreuve. */
    protected $hidden = ['question_ids'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'finished_at' => 'datetime', 'question_ids' => 'array'];
    }

    /** @return BelongsTo<Season, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /** @return BelongsTo<Sponsor, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    /** @return HasMany<TournamentEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(TournamentEntry::class);
    }

    /** Les lots du tournoi, attribués d'après son classement (module Lots). */
    public function rewards(): HasMany
    {
        return $this->hasMany(Reward::class);
    }

    public function auditIdentity(): array
    {
        return ['name' => $this->name];
    }
}
