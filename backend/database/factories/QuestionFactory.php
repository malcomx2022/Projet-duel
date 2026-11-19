<?php

namespace Database\Factories;

use App\Models\AdminUser;
use App\Models\Question;
use App\Models\QuestionTranslation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Question> */
class QuestionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'theme' => fake()->randomElement(config('duel.themes')),
            'event' => null,
            'difficulty' => fake()->numberBetween(1, 3),
            'correct_index' => fake()->numberBetween(0, 3),
            'source' => 'Source de test',
            'status' => 'draft',
            'author_id' => AdminUser::factory(),
            'country' => 'BJ',
        ];
    }

    public function published(): static
    {
        return $this->state(['status' => 'published', 'validated_at' => now()]);
    }

    /** Ajoute une traduction par langue donnée. Sans cet appel, la question n'a aucun texte. */
    public function translated(string ...$locales): static
    {
        return $this->afterCreating(function (Question $question) use ($locales) {
            foreach ($locales as $locale) {
                QuestionTranslation::factory()->create(['question_id' => $question->id, 'locale' => $locale]);
            }
        });
    }

    /**
     * Banque jouable : une question publiée par thème et par difficulté (21), en français et en anglais,
     * du même auteur. Assez pour tirer 7 questions dans 4 thèmes avec 2 faciles, 3 moyennes, 2 difficiles.
     *
     * @return Collection<int, Question>
     */
    public static function playableBank(): Collection
    {
        $author = AdminUser::factory()->create();
        $bank = new Collection;

        foreach (config('duel.themes') as $theme) {
            foreach ([1, 2, 3] as $difficulty) {
                $bank->push(Question::factory()->published()->translated('fr', 'en')->create([
                    'theme' => $theme, 'difficulty' => $difficulty, 'author_id' => $author->id,
                ]));
            }
        }

        return $bank;
    }
}
