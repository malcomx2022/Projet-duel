<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** L'inscription d'un joueur à un tournoi, sa partie, et son rang une fois le tournoi clos. */
class TournamentEntry extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['tournament_id', 'player_id'];

    protected function casts(): array
    {
        return ['score' => 'integer', 'elapsed_ms' => 'integer', 'rank' => 'integer'];
    }

    /** @return BelongsTo<Tournament, $this> */
    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }
}
