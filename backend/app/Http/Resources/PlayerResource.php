<?php

namespace App\Http\Resources;

use App\Models\Player;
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
            'streak_days' => $this->streak_days,
            'phone_verified' => $this->phone_verified_at !== null,
        ];
    }
}
