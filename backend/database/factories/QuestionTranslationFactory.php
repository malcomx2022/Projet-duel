<?php

namespace Database\Factories;

use App\Models\Question;
use App\Models\QuestionTranslation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QuestionTranslation> */
class QuestionTranslationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'question_id' => Question::factory(),
            'locale' => 'fr',
            'prompt' => rtrim(fake()->sentence(), '.').' ?',
            'answers' => ['Réponse A', 'Réponse B', 'Réponse C', 'Réponse D'],
            'explanation' => fake()->sentence(),
        ];
    }
}
