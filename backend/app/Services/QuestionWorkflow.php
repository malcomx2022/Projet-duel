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
     *                                      correct_number (1 à 4), theme, event, difficulty, valid_from, valid_until, source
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
                'valid_from' => $data['valid_from'] ?? null,
                'valid_until' => $data['valid_until'] ?? null,
            ];

            if ($question) {
                // Une question « À valider » que l'on modifie repart en Brouillon : ce qui se publie a été relu
                // tel quel par une autre personne que celle qui l'a écrit en dernier (règle 4 du projet).
                // last_edited_by retient qui : la policy (validate) et publish() l'écartent de la validation.
                $question->forceFill(['last_edited_by' => $author->id])
                    ->update($attributes + ($question->status === 'pending' ? ['status' => 'draft'] : []));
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
        $this->move($question, ['draft', 'retired'], ['status' => 'pending']);
    }

    /** À valider → Publiée : la question entre dans le tirage. */
    public function publish(Question $question, AdminUser $validator): void
    {
        $this->requireSource($question);
        $this->move($question, ['pending'], ['status' => 'published', 'validated_by' => $validator->id, 'validated_at' => now()], $validator);
        // Relue et republiée : les signalements d'avant sont traités, sinon un seul nouveau la suspendrait de nouveau.
        $this->closeReports($question, $validator->id, 'republished');
        app(Webhooks::class)->dispatch('question.published', ['id' => $question->id, 'theme' => $question->theme, 'difficulty' => $question->difficulty]);
    }

    /** À valider → Brouillon. */
    public function reject(Question $question): void
    {
        $this->move($question, ['pending'], ['status' => 'draft']);
    }

    /** Publiée → Retirée : la question sort du tirage. Une question suspendue par des signalements (À valider) se retire aussi. */
    public function retire(Question $question): void
    {
        $this->move($question, ['published', 'pending'], ['status' => 'retired']);
        $this->closeReports($question, auth('admin')->id(), 'retired');
    }

    /** Referme les signalements ouverts de la question, avec une ligne au journal comme le module Signalements. */
    private function closeReports(Question $question, ?int $by, string $decision): void
    {
        $closed = DB::table('question_reports')->where('question_id', $question->id)->where('status', 'open')
            ->update(['status' => 'handled', 'handled_by' => $by, 'handled_at' => now(), 'updated_at' => now()]);

        if ($closed > 0) {
            Audit::record('question_report.handled', $question, null, array_filter(['ref' => $question->ref]) + [
                'reports' => $closed, 'decision' => $decision,
            ]);
        }
    }

    /**
     * Change le statut après l'avoir relu sous verrou : le bouton a pu être affiché avant qu'un autre membre n'agisse.
     *
     * @param  list<string>  $from  Statuts d'où l'étape est permise
     * @param  array<string, mixed>  $changes
     * @param  AdminUser|null  $validator  Pour une publication : ni l'auteur ni le dernier éditeur, relus sous le verrou
     *
     * @throws DomainException La question n'est plus à l'un de ces statuts, ou le valideur l'a écrite
     */
    private function move(Question $question, array $from, array $changes, ?AdminUser $validator = null): void
    {
        DB::transaction(function () use ($question, $from, $changes, $validator) {
            $current = Question::whereKey($question->id)->lockForUpdate()->first(['status', 'author_id', 'last_edited_by']);

            if (! in_array($current?->status, $from, true)) {
                throw new DomainException(__('admin.questions.stale'));
            }

            if ($validator && $current->writtenBy($validator)) {
                throw new DomainException(__('admin.questions.own_question'));
            }

            $question->forceFill($changes)->save();
        });
    }

    /** @throws DomainException Règle du projet : rien ne se soumet ni ne se publie sans source */
    private function requireSource(Question $question): void
    {
        if (! $question->hasSource()) {
            throw new DomainException(__('admin.questions.source_required'));
        }
    }
}
