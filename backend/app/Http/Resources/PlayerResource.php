<?php

namespace App\Http\Resources;

use App\Models\Player;
use App\Services\Settings;
use App\Services\Streak;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Player */
class PlayerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nickname' => $this->nickname,
            'city' => $this->city,
            'country' => $this->country,
            'locale' => $this->locale,
            'elo' => $this->elo,
            // La série en cours : zéro dès qu'elle est cassée, même si la base garde l'ancien compte.
            'streak_days' => Streak::current(
                ...$this->streak(),
                day: now(config('duel.timezone'))->toDateString(),
                jokersPerWeek: (int) app(Settings::class)->get('streak.jokers_per_week', 0),
            ),
            'phone_verified' => $this->phone_verified_at !== null,
        ];
    }
}
