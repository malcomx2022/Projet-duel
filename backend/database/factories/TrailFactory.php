<?php

namespace Database\Factories;

use App\Models\Trail;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Trail> Parcours fictif de test, en brouillon, avec son nom français. */
class TrailFactory extends Factory
{
    public function definition(): array
    {
        return ['type' => 'self_guided', 'price_xof' => 2000, 'price_eur' => 10];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (Trail $trail) => $trail->translations()->create([
            'locale' => 'fr', 'name' => 'Parcours de test', 'summary' => 'Un parcours fictif, pour les tests.',
        ]));
    }

    public function published(): static
    {
        return $this->state(['status' => Trail::PUBLISHED]);
    }
}
