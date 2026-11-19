<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Question;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Vie d'une question dans l'administration : rédaction, puis Brouillon → À valider → Publiée → Retirée.
 * Qui a le droit de faire quoi est dans QuestionPolicy ; ici, ce que chaque étape écrit.
 * Chaque changement passe par le modèle, donc par le journal d'audit (trait Auditable).
 */
class QuestionWorkflow
{
    /**
     * Crée la question (au statut Brouillon) ou la modifie, avec ses textes.
     *
     * @param  array<string, mixed>  $data  Formulaire de QuestionResource : fr, en (prompt, answers, explanation),
     *                                      correct_number (1 à 4), theme, event, difficulty, source
     */
    public function save(?Question $question, array $data, AdminUser $author): Question
    {
        return DB::transaction(function () use ($question, $data, $author) {
            $attributes = [
                'theme' => $data['theme'],
                'event' => $data['event'] ?? null,
                'difficulty' => (int) $data['difficulty'],
                'correct_index' => (int) $data['correct_number'] - 1,
                'source' => $data['source'] ?? null,
            ];

            if ($question) {
                $question->update($attributes);
            } else {
                $question = Question::create($attributes + ['status' => 'draft', 'author_id' => $author->id]);
            }

            foreach (['fr', 'en'] as $locale) {
                $text = $data[$locale] ?? [];

                // Seul l'anglais peut être vide (le formulaire exige le français) : vidé, sa traduction disparaît.
                if (blank($text['prompt'] ?? null)) {
                    $question->translations()->where('locale', $locale)->get()->each->delete();

                    continue;
                }

                $question->translations()->updateOrCreate(['locale' => $locale], [
                    'prompt' => $text['prompt'],
                    'answers' => array_values($text['answers']),
                    'explanation' => $text['explanation'] ?? null,
                ]);
            }

            return $question;
        });
    }

    /** Brouillon ou Retirée → À valider. */
    public function submit(Question $question): void
    {
        $this->requireSource($question);
        $question->update(['status' => 'pending']);
    }

    /** À valider → Publiée : la question entre dans le tirage. */
    public function publish(Question $question, AdminUser $validator): void
    {
        $this->requireSource($question);
        $question->forceFill(['status' => 'published', 'validated_by' => $validator->id, 'validated_at' => now()])->save();
    }

    /** À valider → Brouillon. */
    public function reject(Question $question): void
    {
        $question->update(['status' => 'draft']);
    }

    /** Publiée → Retirée : la question sort du tirage. */
    public function retire(Question $question): void
    {
        $question->update(['status' => 'retired']);
    }

    /** @throws DomainException Règle du projet : rien ne se soumet ni ne se publie sans source */
    private function requireSource(Question $question): void
    {
        if (! $question->hasSource()) {
            throw new DomainException(__('admin.questions.source_required'));
        }
    }
}
