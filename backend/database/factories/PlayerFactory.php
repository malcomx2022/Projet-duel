<?php

namespace Database\Factories;

use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Player> */
class PlayerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nickname' => fake()->regexify('[A-Za-z]{6}_[0-9]{3}'),
            'city' => 'Ouidah',
            'country' => 'BJ',
            'locale' => 'fr',
        ];
    }
}
