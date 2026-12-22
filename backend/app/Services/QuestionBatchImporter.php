<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Question;
use App\Models\QuestionImport;
use App\Models\QuestionTranslation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Exception\OpenSpoutException;

/**
 * « Import en lot » de l'administration (lot 8) : une question par ligne, au format
 * « énoncé | réponse 1; réponse 2; réponse 3; réponse 4 | numéro de la bonne réponse | explication | source ».
 * Ou le canevas Excel de contenu/questions/, téléversé (importFile).
 * Les lignes valides entrent en brouillon ; les autres restent au rapport, avec leur numéro et la raison du rejet.
 * Rien n'est soumis ni publié : c'est le travail du valideur. Les règles et la création sont celles de QuestionImporter.
 */
class QuestionBatchImporter
{
    public const MAX_LINES = 200;

    /** Les lignes préparées dans contenu/questions/canevas-questions.xlsx. */
    public const MAX_FILE_ROWS = 500;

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

        $rows = [];
        foreach ($lines as $index => $line) {
            $entry = $this->read($line);
            $rows[$index + 1] = ['entry' => is_array($entry) ? $entry + $shared : $entry, 'text' => $line];
        }

        return $this->run($rows, ['theme' => $theme, 'event' => $event, 'difficulty' => $difficulty], $author);
    }

    /**
     * Le canevas Excel de contenu/questions/ : chaque ligne porte sa ref, son thème, sa difficulté et son événement.
     * Mêmes règles que la commande questions:import (source obligatoire, ref unique), mais ligne par ligne et en brouillon.
     *
     * @param  string  $name  Nom du fichier choisi par le membre, pour le journal
     *
     * @throws ValidationException Fichier illisible, vide ou trop long, sous la clé « file » : rien n'est créé
     */
    public function importFile(string $path, string $name, AdminUser $author): QuestionImport
    {
        try {
            $entries = $this->importer->readSheet($path);
        } catch (OpenSpoutException) {
            throw ValidationException::withMessages(['file' => [__('admin.imports.file_unreadable')]]);
        }

        if ($entries === []) {
            throw ValidationException::withMessages(['file' => [__('admin.imports.file_empty')]]);
        }
        if (count($entries) > self::MAX_FILE_ROWS) {
            throw ValidationException::withMessages(['file' => [__('admin.imports.too_many', ['max' => self::MAX_FILE_ROWS])]]);
        }

        $rows = array_map(fn (array $entry) => ['entry' => $entry, 'text' => trim("{$entry['ref']} {$entry['fr']['enonce']}")], $entries);

        // Thème, événement et difficulté varient d'une ligne à l'autre : l'import n'en porte aucun.
        return $this->run($rows, ['theme' => null, 'event' => null, 'difficulty' => null], $author, $name);
    }

    /**
     * Crée l'import, ses brouillons et son rapport.
     *
     * @param  array<int, array{entry: array<string, mixed>|string, text: string}>  $rows  Numéro de ligne => entrée lue, ou raison du rejet
     * @param  array{theme: ?string, event: ?string, difficulty: ?int}  $attributes
     * @param  string|null  $file  Nom du fichier ; nul pour un texte collé, dont les refs se fabriquent et la source peut manquer
     */
    private function run(array $rows, array $attributes, AdminUser $author, ?string $file = null): QuestionImport
    {
        $themes = array_flip(__('admin.themes', locale: 'fr'));

        return DB::transaction(function () use ($rows, $attributes, $author, $file, $themes) {
            $import = QuestionImport::create($attributes + ['admin_user_id' => $author->id, 'lines_total' => count($rows)]);
            $errors = [];

            // Sans événement de modèle : l'import écrit sa propre ligne au journal, pas une par question.
            Question::withoutEvents(function () use ($rows, $themes, $author, $file, $import, &$errors) {
                $seen = [];
                $refs = [];

                foreach ($rows as $number => ['entry' => $entry, 'text' => $text]) {
                    $reason = is_string($entry) ? $entry : null;

                    if ($reason === null) {
                        if ($file === null) {
                            $entry['ref'] = "import-{$import->id}-{$number}";
                        }
                        // L'énoncé s'enregistre normalisé (espaces insécables et multiples ramenés à une espace) :
                        // c'est sous cette forme que les doublons se comparent, ici et en base.
                        $entry['fr']['enonce'] = Str::squish((string) $entry['fr']['enonce']);
                        $prompt = Str::lower($entry['fr']['enonce']);
                        $ref = $entry['ref'];
                        $invalid = $this->importer->check($entry, array_keys($themes), $file !== null);
                        // ponytail: deux recherches par ligne, 500 lignes au plus ; à regrouper si l'import grossit.
                        $reason = match (true) {
                            $invalid !== [] => implode(' ', $invalid),
                            isset($refs[$ref]) => "référence déjà présente à la ligne {$refs[$ref]}",
                            // Même retirée ou supprimée depuis, comme la commande questions:import.
                            Question::withTrashed()->where('ref', $ref)->exists() => 'référence déjà présente dans la banque',
                            isset($seen[$prompt]) => "énoncé déjà présent à la ligne {$seen[$prompt]}",
                            // Normalisé côté base aussi : une question saisie à la main peut porter une espace insécable.
                            QuestionTranslation::whereRaw("lower(btrim(regexp_replace(prompt, ?, ' ', 'g'))) = ?", ["[\\s\u{00A0}\u{202F}]+", $prompt])->exists() => 'énoncé déjà présent dans la banque',
                            default => null,
                        };
                    }

                    if ($reason !== null) {
                        $errors[] = ['line' => $number, 'reason' => $reason, 'text' => Str::limit($text, 200)];

                        continue;
                    }

                    $refs[$ref] = $seen[$prompt] = $number;
                    $this->importer->store($entry, $themes, $author, 'draft', $import->id);
                }
            });

            $import->update(['created_count' => count($rows) - count($errors), 'rejected_count' => count($errors), 'errors' => $errors]);

            Audit::record('question.imported', null, null, ($file === null ? [] : ['file' => $file]) + [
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
