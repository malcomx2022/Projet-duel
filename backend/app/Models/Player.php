<?php

namespace App\Models;

use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/** Joueur invité : identifié par son ULID et son jeton Sanctum, sans mot de passe. */
class Player extends Authenticatable
{
    /** @use HasFactory<PlayerFactory> */
    use HasApiTokens, HasFactory, HasUlids, SoftDeletes;

    protected $fillable = ['nickname', 'city', 'country', 'locale', 'device_hash'];

    /**
     * État de la série, dans l'ordre des paramètres de App\Services\Streak.
     *
     * @return array{0: ?string, 1: int, 2: ?string} Dernier défi joué, série, dernier joker utilisé
     */
    public function streak(): array
    {
        return [$this->last_played_on?->toDateString(), (int) $this->streak_days, $this->streak_joker_used_on?->toDateString()];
    }

    /**
     * Les appareils abonnés à la notification du navigateur (lot 8).
     *
     * @return HasMany<PushSubscription, $this>
     */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'datetime',
            'last_played_on' => 'date',
            'streak_joker_used_on' => 'date',
            'trail_offer_shown_on' => 'date',
            'is_staff' => 'boolean',
            'notifications_opt_in_at' => 'datetime',
        ];
    }
}
