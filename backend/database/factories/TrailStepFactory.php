<?php

namespace Database\Factories;

use App\Models\Trail;
use App\Models\TrailStep;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TrailStep> Étape fictive : donner la position dès qu'un parcours en a plusieurs. */
class TrailStepFactory extends Factory
{
    public function definition(): array
    {
        return ['trail_id' => Trail::factory(), 'position' => 1, 'qr_code' => 'CODE-1', 'answer' => 'réponse'];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (TrailStep $step) => $step->translations()->create([
            'locale' => 'fr', 'title' => "Étape {$step->position}", 'story' => 'Récit de test.', 'riddle' => 'Énigme de test ?',
        ]));
    }
}
