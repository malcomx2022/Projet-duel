<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Player;
use App\Models\Question;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Signalement d'une question par un joueur qui y a répondu. Au seuil de reports.suspend_after signalements
 * ouverts, la question repasse « À valider » : elle sort du tirage et attend le valideur culturel.
 */
class QuestionReports
{
    public function __construct(private Settings $settings) {}

    /**
     * Traite d'un coup tous les signalements ouverts d'une question (administration).
     * Avec $retire, la question sort du jeu ; sinon elle garde son statut : remise « À valider » par le seuil,
     * elle se republie dans le module Questions.
     *
     * @return int Nombre de signalements traités
     */
    public function handle(Question $question, AdminUser $by, bool $retire): int
    {
        return DB::transaction(function () use ($question, $by, $retire) {
            $handled = DB::table('question_reports')
                ->where('question_id', $question->id)
                ->where('status', 'open')
                ->update(['status' => 'handled', 'handled_by' => $by->id, 'handled_at' => now(), 'updated_at' => now()]);

            if ($handled === 0) {
                return 0;
            }

            if ($retire) {
                app(QuestionWorkflow::class)->retire($question);
            }

            // Une ligne au journal pour le lot de signalements, pas une par joueur.
            Audit::record('question_report.handled', $question, null, array_filter(['ref' => $question->ref]) + [
                'reports' => $handled, 'decision' => $retire ? 'retired' : 'dismissed',
            ]);

            return $handled;
        });
    }

    /**
     * @throws AccessDeniedHttpException Le joueur n'a jamais répondu à cette question
     * @throws ConflictHttpException Il l'a déjà signalée
     */
    public function report(Player $player, int $questionId, string $reason): void
    {
        $answered = DB::table('duel_answers')
            ->join('duel_questions', fn ($join) => $join
                ->on('duel_questions.duel_id', '=', 'duel_answers.duel_id')
                ->on('duel_questions.position', '=', 'duel_answers.position'))
            ->where('duel_answers.player_id', $player->id)
            ->where('duel_questions.question_id', $questionId)
            ->whereNotNull('duel_answers.answered_at')
            // Une question close d'office après un abandon n'a jamais été montrée : même heure d'envoi et de clôture.
            ->whereColumn('duel_answers.served_at', '<', 'duel_answers.answered_at')
            ->exists();

        if (! $answered) {
            throw new AccessDeniedHttpException;
        }

        DB::transaction(function () use ($player, $questionId, $reason) {
            // Verrou sur la question : deux signalements simultanés ne franchissent pas le seuil chacun de son côté.
            $question = Question::whereKey($questionId)->lockForUpdate()->firstOrFail();

            try {
                DB::table('question_reports')->insert([
                    'question_id' => $questionId, 'player_id' => $player->id, 'reason' => $reason, 'status' => 'open',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new ConflictHttpException;
            }

            $open = DB::table('question_reports')->where('question_id', $questionId)->where('status', 'open')->count();

            if ($question->status === 'published' && $open >= $this->settings->int('reports.suspend_after')) {
                // Sans événement de modèle : la ligne « question.suspended » ci-dessous suffit au journal.
                $question->updateQuietly(['status' => 'pending']);

                // Aucun membre de l'équipe n'est connecté : le journal note l'auteur « Système ».
                Audit::record('question.suspended', $question, ['status' => 'published'], [
                    'ref' => $question->ref, 'status' => 'pending', 'open_reports' => $open,
                ]);
            }
        });
    }
}
