<?php

namespace App\Models;

use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/** Joueur invité : identifié par son ULID et son jeton Sanctum, sans mot de passe. */
class Player extends Authenticatable
{
    /** @use HasFactory<PlayerFactory> */
    use HasApiTokens, HasFactory, HasUlids, SoftDeletes;

    protected $fillable = ['nickname', 'city', 'country', 'locale', 'device_hash'];

    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'datetime',
            'last_played_on' => 'date',
            'streak_joker_used_on' => 'date',
            'is_staff' => 'boolean',
        ];
    }
}
