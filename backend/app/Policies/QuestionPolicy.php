<?php

namespace App\Policies;

use App\Models\AdminUser;
use App\Models\Question;

/**
 * Module « Questions » : ouvert au valideur culturel et à l'administrateur (AdminRole::allows).
 * Eux seuls publient, donc ; et jamais leur propre question. Aucune question ne se supprime, elle se retire.
 */
class QuestionPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role->allows('questions');
    }

    public function view(AdminUser $user, Question $question): bool
    {
        return $user->role->allows('questions');
    }

    public function create(AdminUser $user): bool
    {
        return $user->role->allows('questions');
    }

    // Une question publiée est en jeu : on la retire avant de la modifier.
    public function update(AdminUser $user, Question $question): bool
    {
        return $user->role->allows('questions') && $question->status !== 'published';
    }

    public function submit(AdminUser $user, Question $question): bool
    {
        return $user->role->allows('questions') && in_array($question->status, ['draft', 'retired'], true);
    }

    // Ni l'auteur ni le dernier à l'avoir modifiée ne valident la question : la relecture est celle d'une autre personne.
    public function validate(AdminUser $user, Question $question): bool
    {
        return $user->role->allows('questions') && $question->status === 'pending' && ! $question->writtenBy($user);
    }

    public function reject(AdminUser $user, Question $question): bool
    {
        return $user->role->allows('questions') && $question->status === 'pending';
    }

    public function retire(AdminUser $user, Question $question): bool
    {
        return $user->role->allows('questions') && $question->status === 'published';
    }

    // Module « Signalements » : classer sans suite est ouvert au support aussi.
    public function dismissReports(AdminUser $user, Question $question): bool
    {
        return $user->role->allows('reports') && $question->reports()->where('status', 'open')->exists();
    }

    // Retirer une question est une décision de contenu : il faut aussi le droit sur le module Questions.
    // Seule une question en jeu ou suspendue par le seuil (À valider) se retire.
    public function retireReported(AdminUser $user, Question $question): bool
    {
        return $user->role->allows('questions') && in_array($question->status, ['published', 'pending'], true)
            && $this->dismissReports($user, $question);
    }

    public function delete(AdminUser $user, Question $question): bool
    {
        return false;
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
