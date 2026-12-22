<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Question;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Importe un fichier de contenu/questions/ (format : contenu/questions/README.md).
 * Les questions entrent au statut « À valider » : seul le valideur culturel publie, dans l'administration.
 * Tout ou rien : une seule question invalide et rien n'est créé.
 *
 * check() et store() servent aussi l'« Import en lot » de l'administration (QuestionBatchImporter, lot 8) :
 * mêmes règles, même création, mais ligne par ligne et en brouillon.
 */
class QuestionImporter
{
    /**
     * @param  bool  $requireSource  Faux pour le seul seeder de développement, dont les sources restent à compléter.
     * @return array{created: int, skipped: int}
     *
     * @throws ValidationException Liste des erreurs sous la clé « file », avec le numéro de chaque question.
     */
    public function import(string $path, AdminUser $author, bool $requireSource = true): array
    {
        $entries = str_ends_with(strtolower($path), '.xlsx')
            ? array_values($this->readSheet($path))
            : json_decode((string) file_get_contents($path), true);

        if (! is_array($entries) || ! array_is_list($entries)) {
            throw ValidationException::withMessages(['file' => ['Le fichier doit contenir une liste JSON de questions.']]);
        }

        // Le fichier porte le libellé français du thème ; la base garde son code.
        $themes = array_flip(__('admin.themes', locale: 'fr'));

        $errors = [];
        foreach ($entries as $index => $entry) {
            $label = sprintf('Question %d (%s)', $index + 1, is_array($entry) ? ($entry['ref'] ?? 'sans ref') : 'illisible');

            foreach ($this->check($entry, array_keys($themes), $requireSource) as $message) {
                $errors[] = "{$label} : {$message}";
            }
        }

        $refs = array_column(array_filter($entries, 'is_array'), 'ref');
        foreach (array_keys(array_filter(array_count_values(array_filter($refs, 'is_string')), fn (int $n) => $n > 1)) as $ref) {
            $errors[] = "La référence {$ref} apparaît plusieurs fois dans le fichier.";
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => $errors]);
        }

        return DB::transaction(function () use ($entries, $refs, $themes, $author, $path) {
            // Une question déjà importée n'est ni recréée ni modifiée, même retirée ou supprimée depuis.
            $existing = Question::withTrashed()->whereIn('ref', $refs)->pluck('ref')->all();
            $created = 0;

            // Sans événement de modèle : l'import écrit sa propre ligne au journal, plus bas, pas une par question.
            Question::withoutEvents(function () use ($entries, $existing, $themes, $author, &$created) {
                foreach ($entries as $entry) {
                    if (in_array($entry['ref'], $existing, true)) {
                        continue;
                    }

                    $this->store($entry, $themes, $author, 'pending');
                    $created++;
                }
            });

            $result = ['created' => $created, 'skipped' => count($entries) - $created];

            // Une seule ligne au journal par import, pas une par question.
            Audit::record('question.imported', null, null, ['file' => basename($path), 'author' => $author->email] + $result);

            return $result;
        });
    }

    /**
     * Le canevas Excel (contenu/questions/canevas-questions.xlsx) : feuille « Questions », une question par ligne,
     * en-têtes en première ligne. Chaque ligne devient l'entrée du format JSON ; les contrôles restent ceux de check().
     * Les colonnes inconnues (rédacteur, remarques…) et les lignes vides sont ignorées.
     *
     * @return array<int, array<string, mixed>> Numéro de ligne dans Excel => entrée
     */
    public function readSheet(string $path): array
    {
        // Les lignes vides se lisent aussi : sans elles, les numéros de ligne ne seraient plus ceux d'Excel.
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new XlsxReader($options);
        $reader->open($path);
        $rows = null;

        foreach ($reader->getSheetIterator() as $sheet) {
            if ($sheet->getName() !== 'Questions') {
                continue;
            }

            $rows = [];
            $number = 0;
            foreach ($sheet->getRowIterator() as $row) {
                // Nombres d'Excel (2.0) ramenés à l'entier, textes sans espaces autour, cases vides à null.
                // Une date (« août 1960 » convertie par Excel) redevient du texte, au format français.
                $cells = array_map(fn ($cell) => match (true) {
                    $cell instanceof DateTimeInterface => $cell->format('d/m/Y'),
                    is_float($cell) && floor($cell) === $cell => (int) $cell,
                    is_string($cell) => trim($cell) === '' ? null : trim($cell),
                    default => $cell,
                }, $row->toArray());
                $number++;

                if (array_filter($cells, fn ($value) => $value !== null) !== []) {
                    $rows[$number] = $cells;
                }
            }
        }
        $reader->close();

        // Feuille renommée : sans ce contrôle, l'import « réussirait » avec zéro question.
        if ($rows === null) {
            throw ValidationException::withMessages(['file' => ['Feuille « Questions » introuvable dans le canevas.']]);
        }

        $headers = array_map(fn ($header) => strtolower((string) $header), reset($rows) ?: []);
        unset($rows[array_key_first($rows)]);
        $entries = [];

        foreach ($rows as $number => $cells) {
            $line = array_combine($headers, array_pad(array_slice($cells, 0, count($headers)), count($headers), null));

            if (array_filter($line, fn ($value) => $value !== null) === []) {
                continue;
            }

            // Colonnes de texte : un nombre saisi (ref 1960, source 2026) reste du texte. Seules difficulte et
            // bonne_reponse sont des nombres.
            $text = fn (string $key) => isset($line[$key]) ? (string) $line[$key] : null;

            $entry = ['ref' => $text('ref'), 'difficulte' => $line['difficulte'] ?? null, 'bonne_reponse' => $line['bonne_reponse'] ?? null];
            foreach (['theme', 'evenement', 'source'] as $key) {
                $entry[$key] = $text($key);
            }

            foreach (['fr', 'en'] as $locale) {
                $fields = [
                    'enonce' => $text("{$locale}_enonce"),
                    'reponses' => array_map(fn ($n) => $text("{$locale}_reponse_{$n}"), [1, 2, 3, 4]),
                    'explication' => $text("{$locale}_explication"),
                ];

                // L'anglais est facultatif : sans aucune case remplie, la question n'a pas de traduction.
                if ($locale === 'fr' || $fields['enonce'] !== null || array_filter($fields['reponses']) !== []) {
                    $entry[$locale] = $fields;
                }
            }

            $entries[$number] = $entry;
        }

        return $entries;
    }

    /**
     * @param  array<string, mixed>  $entry  Une entrée déjà contrôlée par check()
     * @param  array<string, string>  $themes  Libellé français => code
     */
    public function store(array $entry, array $themes, AdminUser $author, string $status, ?int $importId = null): void
    {
        $question = new Question([
            'ref' => $entry['ref'],
            'theme' => $themes[$entry['theme']],
            'event' => $entry['evenement'] ?? null,
            'difficulty' => $entry['difficulte'],
            'correct_index' => $entry['bonne_reponse'] - 1,
            'source' => $entry['source'] ?? null,
            'status' => $status,
            'author_id' => $author->id,
        ]);
        $question->import_id = $importId;
        $question->save();

        foreach (['fr', 'en'] as $locale) {
            // « en »: {} ou [] passe la validation (nullable) : vide, c'est une question sans traduction.
            if (! empty($entry[$locale])) {
                $question->translations()->create([
                    'locale' => $locale,
                    'prompt' => $entry[$locale]['enonce'],
                    'answers' => $entry[$locale]['reponses'],
                    'explanation' => $entry[$locale]['explication'] ?? null,
                ]);
            }
        }
    }

    /**
     * @param  list<string>  $themes
     * @return list<string>
     */
    public function check(mixed $entry, array $themes, bool $requireSource): array
    {
        if (! is_array($entry)) {
            return ["ce n'est pas un objet JSON."];
        }

        return Validator::make($entry, [
            'ref' => ['required', 'string', 'max:64'],
            'bonne_reponse' => ['required', 'integer', 'between:1,4'],
            'theme' => ['required', Rule::in($themes)],
            'difficulte' => ['required', 'integer', 'between:1,3'],
            // Identifiant de l'événement de la saison (seasons.event), par exemple « vodun_days »
            // Revue fonctionnelle du 12 décembre : une coquille ne comptait jamais dans la part d'événement.
            'evenement' => ['nullable', 'string', Rule::in(config('duel.events'))],
            // « À compléter » n'est pas une source
            'source' => $requireSource ? ['required', 'string', 'not_regex:/^\s*[àa] compl[ée]ter/iu'] : ['nullable', 'string'],
            'fr' => ['required', 'array'],
            'fr.enonce' => ['required', 'string'],
            'fr.reponses' => ['required', 'array', 'size:4'],
            'fr.reponses.*' => ['required', 'string', 'distinct'],
            'fr.explication' => ['nullable', 'string'],
            'en' => ['nullable', 'array'],
            'en.enonce' => ['required_with:en', 'string'],
            'en.reponses' => ['required_with:en', 'array', 'size:4'],
            'en.reponses.*' => ['required', 'string', 'distinct'],
            'en.explication' => ['nullable', 'string'],
        ])->errors()->all();
    }
}
