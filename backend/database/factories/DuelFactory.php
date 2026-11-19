<?php

namespace Database\Factories;

use App\Models\Duel;
use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Duel> */
class DuelFactory extends Factory
{
    /** Par défaut : un duel direct entre deux joueurs, en cours. Les questions s'attachent à part. */
    public function definition(): array
    {
        return [
            'mode' => 'live',
            'player_a_id' => Player::factory(),
            'player_b_id' => Player::factory(),
            'seed' => fake()->numberBetween(1, 1_000_000_000),
            'state' => 'playing',
        ];
    }

    public function daily(): static
    {
        return $this->state(['mode' => 'daily', 'player_b_id' => null]);
    }
}
