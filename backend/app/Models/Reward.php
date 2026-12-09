<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lot offert par un sponsor pour une saison. Statuts : to_assign, assigned, delivered. */
class Reward extends Model
{
    use Auditable;

    protected $fillable = ['label', 'season_id', 'sponsor_id', 'condition', 'winner_id', 'status', 'tournament_id'];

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

    /** @return BelongsTo<Player, $this> */
    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    /** Avec les comptes supprimés : la colonne Gagnant montre alors le pseudo neutre du compte effacé. */
    public function winner(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'winner_id')->withTrashed();
    }

    public function auditIdentity(): array
    {
        return ['label' => $this->label];
    }
}
