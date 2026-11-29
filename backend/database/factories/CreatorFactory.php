<?php

namespace Database\Factories;

use App\Models\Creator;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Creator> */
class CreatorFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->name(), 'type' => 'guide'];
    }
}
