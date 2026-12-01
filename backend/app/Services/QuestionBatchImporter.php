<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Question;
use App\Models\QuestionImport;
use App\Models\QuestionTranslation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * « Import en lot » de l'administration (lot 8) : une question par ligne, au format
 * « énoncé | réponse 1; réponse 2; réponse 3; réponse 4 | numéro de la bonne réponse | explication | source ».
 * Les lignes valides entrent en brouillon ; les autres restent au rapport, avec leur numéro et la raison du rejet.
 * Rien n'est soumis ni publié : c'est le travail du valideur. Les règles et la création sont celles de QuestionImporter.
 */
class QuestionBatchImporter
{
    public const MAX_LINES = 200;

    public function __construct(private QuestionImporter $importer) {}

    /** @return list<string> Les lignes non vides du texte collé */
    public static function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text)), fn (string $line) => $line !== ''));
    }

    /** @param  string  $theme  Code du thème, le même pour toutes les lignes */
    public function import(string $text, string $theme, ?string $event, int $difficulty, AdminUser $author): QuestionImport
    {
        $lines = self::lines($text);
        // Les règles de QuestionImporter parlent le libellé français du thème ; la base garde son code.
        $themes = array_flip(__('admin.themes', locale: 'fr'));
        $shared = ['theme' => array_search($theme, $themes, true), 'evenement' => $event, 'difficulte' => $difficulty];

        return DB::transaction(function () use ($lines, $themes, $shared, $theme, $event, $difficulty, $author) {
            $import = QuestionImport::create([
                'admin_user_id' => $author->id, 'theme' => $theme, 'event' => $event, 'difficulty' => $difficulty, 'lines_total' => count($lines),
            ]);
            $seen = [];
            $errors = [];

            // Sans événement de modèle : l'import écrit sa propre ligne au journal, pas une par question.
            Question::withoutEvents(function () use ($lines, $themes, $shared, $author, $import, &$seen, &$errors) {
                foreach ($lines as $index => $line) {
                    $number = $index + 1;
                    $entry = $this->read($line);
                    $reason = is_string($entry) ? $entry : null;
                    $prompt = null;

                    if ($reason === null) {
                        $entry += $shared + ['ref' => "import-{$import->id}-{$number}"];
                        // L'énoncé s'enregistre normalisé (espaces insécables et multiples ramenés à une espace) :
                        // c'est sous cette forme que les doublons se comparent, ici et en base.
                        $entry['fr']['enonce'] = Str::squish($entry['fr']['enonce']);
                        $prompt = Str::lower($entry['fr']['enonce']);
                        // ponytail: une recherche par ligne, 200 au plus ; à regrouper si l'import grossit.
                        $reason = match (true) {
                            isset($seen[$prompt]) => "énoncé déjà présent à la ligne {$seen[$prompt]}",
                            // Normalisé côté base aussi : une question saisie à la main peut porter une espace insécable.
                            QuestionTranslation::whereRaw("lower(btrim(regexp_replace(prompt, ?, ' ', 'g'))) = ?", ["[\\s\u{00A0}\u{202F}]+", $prompt])->exists() => 'énoncé déjà présent dans la banque',
                            default => $this->importer->check($entry, array_keys($themes), false)[0] ?? null,
                        };
                    }

                    if ($reason !== null) {
                        $errors[] = ['line' => $number, 'reason' => $reason, 'text' => Str::limit($line, 200)];

                        continue;
                    }

                    $seen[$prompt] = $number;
                    $this->importer->store($entry, $themes, $author, 'draft', $import->id);
                }
            });

            $import->update(['created_count' => count($lines) - count($errors), 'rejected_count' => count($errors), 'errors' => $errors]);

            Audit::record('question.imported', null, null, [
                'import' => $import->id, 'author' => $author->email, 'created' => $import->created_count, 'rejected' => $import->rejected_count,
            ]);

            return $import;
        });
    }

    /** @return array<string, mixed>|string L'entrée lue, ou la raison du rejet (libellés de la démo) */
    private function read(string $line): array|string
    {
        $parts = array_map('trim', explode('|', $line));
        $answers = array_values(array_filter(array_map('trim', explode(';', $parts[1] ?? '')), fn (string $answer) => $answer !== ''));

        return match (true) {
            count($parts) < 5 => 'il faut 5 parties séparées par « | »',
            count($parts) > 5 => 'il y a plus de 5 parties : un « | » de trop',
            $parts[0] === '' => 'énoncé vide',
            count($answers) !== 4 => count($answers).' réponse(s) au lieu de 4',
            count(array_unique(array_map('mb_strtolower', $answers))) !== 4 => 'deux réponses identiques',
            ! ctype_digit($parts[2]) || $parts[2] < 1 || $parts[2] > 4 => 'le numéro de la bonne réponse doit aller de 1 à 4',
            $parts[3] === '' => 'explication vide',
            default => [
                'bonne_reponse' => (int) $parts[2],
                // « À compléter », avec ou sans accents, n'est pas une source : le brouillon reste sans source, et ne se soumettra pas ainsi.
                'source' => preg_match('/^([àa] compl[ée]ter.*)?$/iu', $parts[4]) ? null : $parts[4],
                'fr' => ['enonce' => $parts[0], 'reponses' => $answers, 'explication' => $parts[3]],
            ],
        };
    }
}
