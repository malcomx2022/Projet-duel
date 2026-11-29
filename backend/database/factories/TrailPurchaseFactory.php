<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\Player;
use App\Models\Trail;
use App\Models\TrailPurchase;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TrailPurchase> Achat pour soi, en attente de paiement. */
class TrailPurchaseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'trail_id' => Trail::factory(),
            'buyer_id' => Player::factory(),
            'beneficiary_id' => fn (array $attributes) => $attributes['buyer_id'],
            'payment_id' => fn (array $attributes) => Payment::factory()->create([
                'player_id' => $attributes['buyer_id'], 'product' => "trail:{$attributes['trail_id']}",
            ])->id,
        ];
    }
}
