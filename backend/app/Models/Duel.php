<?php

namespace App\Models;

use Database\Factories\DuelFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un duel. Modes : live (deux joueurs présents), async (le joueur A contre la partie enregistrée du joueur B
 * dans source_duel_id), daily (défi du jour, joueur A seul). États : searching, playing, finished, cancelled.
 */
class Duel extends Model
{
    /** @use HasFactory<DuelFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'mode', 'season_id', 'player_a_id', 'player_b_id', 'seed', 'state',
        'source_duel_id', 'daily_challenge_id', 'winner_id', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'seed' => 'integer', 'score_a' => 'integer', 'score_b' => 'integer',
            'elo_delta_a' => 'integer', 'elo_delta_b' => 'integer',
            'city_points_a' => 'integer', 'city_points_b' => 'integer',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<Question, $this> */
    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'duel_questions')->withPivot('position', 'decisive')->orderByPivot('position');
    }

    /** @return HasMany<DuelAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(DuelAnswer::class);
    }

    /** @return HasMany<CheatFlag, $this> */
    public function flags(): HasMany
    {
        return $this->hasMany(CheatFlag::class);
    }

    /**
     * Un joueur supprimé (compte invité fusionné, par exemple) reste lisible : sans lui, la clôture du duel échouerait.
     *
     * @return BelongsTo<Player, $this>
     */
    public function playerA(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_a_id')->withTrashed();
    }

    /** @return BelongsTo<Player, $this> */
    public function playerB(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_b_id')->withTrashed();
    }

    /** @return BelongsTo<DailyChallenge, $this> */
    public function dailyChallenge(): BelongsTo
    {
        return $this->belongsTo(DailyChallenge::class);
    }

    /**
     * Les joueurs qui répondent pendant ce duel. En différé, le joueur B n'est pas là : c'est sa partie
     * enregistrée qui joue.
     *
     * @return list<string>
     */
    public function livePlayerIds(): array
    {
        return $this->mode === 'live'
            ? array_values(array_filter([$this->player_a_id, $this->player_b_id]))
            : [$this->player_a_id];
    }

    /** Côté d'un joueur dans les colonnes score_a / score_b : « a » ou « b ». */
    public function sideOf(string $playerId): string
    {
        return $playerId === $this->player_a_id ? 'a' : 'b';
    }
}
