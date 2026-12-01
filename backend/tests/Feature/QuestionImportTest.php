<?php

use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Question;
use Database\Seeders\DemoQuestionsSeeder;

// Lot 2, tâches A4 et A5 : entrée des questions en base, sans jamais publier.

function questionEntry(array $overrides = []): array
{
    return $overrides + [
        'ref' => 'test-001',
        'statut' => 'a_valider',
        'bonne_reponse' => 2,
        'theme' => 'Histoire',
        'difficulte' => 2,
        'evenement' => 'vodun_days',
        'source' => 'UNESCO, liste du patrimoine mondial',
        'fr' => ['enonce' => 'Énoncé ?', 'reponses' => ['A', 'B', 'C', 'D'], 'explication' => 'Explication.'],
        'en' => ['enonce' => 'Prompt?', 'reponses' => ['A', 'B', 'C', 'D'], 'explication' => 'Explanation.'],
    ];
}

function questionFile(array $entries): string
{
    $path = tempnam(sys_get_temp_dir(), 'questions');
    file_put_contents($path, json_encode($entries, JSON_UNESCAPED_UNICODE));

    return $path;
}

function importAuthor(): AdminUser
{
    return AdminUser::factory()->create(['email' => 'auteur@example.test']);
}

// --- A5 : commande questions:import ---

it('importe une question au statut À valider, avec ses deux traductions', function () {
    $author = importAuthor();

    $this->artisan('questions:import', ['file' => questionFile([questionEntry()]), '--author' => 'auteur@example.test'])
        ->assertSuccessful();

    $question = Question::with('translations')->sole();
    expect($question->only(['ref', 'theme', 'event', 'difficulty', 'correct_index', 'status', 'author_id']))->toBe([
        'ref' => 'test-001', 'theme' => 'history', 'event' => 'vodun_days', 'difficulty' => 2,
        'correct_index' => 1, 'status' => 'pending', 'author_id' => $author->id,
    ])
        ->and($question->validated_by)->toBeNull()
        ->and($question->translations->pluck('prompt', 'locale')->all())->toEqualCanonicalizing(['fr' => 'Énoncé ?', 'en' => 'Prompt?'])
        ->and($question->translations->first()->answers)->toBe(['A', 'B', 'C', 'D']);
});

it('importe une question sans anglais, en français seulement', function () {
    importAuthor();
    $entry = questionEntry();
    unset($entry['en']);

    $this->artisan('questions:import', ['file' => questionFile([$entry]), '--author' => 'auteur@example.test'])->assertSuccessful();

    expect(Question::sole()->translations()->pluck('locale')->all())->toBe(['fr']);
});

it('ne crée pas de doublon quand on relance l\'import', function () {
    importAuthor();
    $first = questionFile([questionEntry()]);
    $second = questionFile([questionEntry(), questionEntry(['ref' => 'test-002'])]);

    $this->artisan('questions:import', ['file' => $first, '--author' => 'auteur@example.test'])->assertSuccessful();
    Question::sole()->update(['status' => 'published']); // publiée entre-temps par le valideur

    $this->artisan('questions:import', ['file' => $second, '--author' => 'auteur@example.test'])
        ->expectsOutputToContain('1 question(s) créée(s)')
        ->assertSuccessful();

    expect(Question::pluck('status', 'ref')->all())->toBe(['test-001' => 'published', 'test-002' => 'pending']);
});

it('refuse tout le fichier dès qu\'une question est invalide, et dit laquelle', function (array $bad) {
    importAuthor();
    $file = questionFile([questionEntry(), questionEntry(['ref' => 'test-002'] + $bad)]);

    $this->artisan('questions:import', ['file' => $file, '--author' => 'auteur@example.test'])
        ->expectsOutputToContain('Question 2 (test-002)')
        ->assertFailed();

    expect(Question::count())->toBe(0)
        ->and(AuditLog::where('action', 'question.imported')->count())->toBe(0);
})->with([
    'sans source' => [['source' => '']],
    'source à compléter' => [['source' => 'À compléter par le valideur']],
    'source à compléter, sans accent' => [['source' => 'A completer par le valideur']],
    'thème inconnu' => [['theme' => 'Cuisine']],
    'difficulté hors bornes' => [['difficulte' => 4]],
    'bonne réponse hors bornes' => [['bonne_reponse' => 5]],
    'trois réponses' => [['fr' => ['enonce' => 'Énoncé ?', 'reponses' => ['A', 'B', 'C']]]],
    'deux réponses identiques' => [['fr' => ['enonce' => 'Énoncé ?', 'reponses' => ['A', 'A', 'C', 'D']]]],
    'anglais incomplet' => [['en' => ['enonce' => 'Prompt?']]],
    'événement mal écrit' => [['evenement' => 'Vodun Days']],
]);

it('refuse une référence répétée dans le fichier', function () {
    importAuthor();

    $this->artisan('questions:import', ['file' => questionFile([questionEntry(), questionEntry()]), '--author' => 'auteur@example.test'])
        ->assertFailed();

    expect(Question::count())->toBe(0);
});

it('écrit une seule ligne au journal par import', function () {
    importAuthor();
    $file = questionFile([questionEntry(), questionEntry(['ref' => 'test-002'])]);

    $this->artisan('questions:import', ['file' => $file, '--author' => 'auteur@example.test'])->assertSuccessful();

    expect(AuditLog::where('action', 'question.imported')->sole()->after)
        ->toMatchArray(['author' => 'auteur@example.test', 'created' => 2, 'skipped' => 0]);
    expect(AuditLog::whereIn('action', ['question.created', 'question_translation.created'])->count())->toBe(0);
});

it('exige un auteur connu et un fichier présent', function (array $arguments) {
    importAuthor();

    $this->artisan('questions:import', $arguments + ['file' => questionFile([questionEntry()])])->assertFailed();

    expect(Question::count())->toBe(0);
})->with([
    'auteur inconnu' => [['--author' => 'inconnu@example.test']],
    'auteur absent' => [[]],
    'fichier absent' => [['file' => 'introuvable.json', '--author' => 'auteur@example.test']],
]);

// --- A4 : seeder de développement ---

it('refuse de publier les questions de la démo hors de l\'environnement local', function () {
    importAuthor();

    expect(fn () => $this->seed(DemoQuestionsSeeder::class))->toThrow(RuntimeException::class, 'local');
    expect(Question::count())->toBe(0);
});

it('publie en local les questions de la démo, classées par thème et par difficulté', function () {
    importAuthor();
    app()->detectEnvironment(fn () => 'local');

    $this->seed(DemoQuestionsSeeder::class);
    $this->seed(DemoQuestionsSeeder::class); // rejouable sans doublon

    $questions = Question::withCount('translations')->get();
    expect($questions)->toHaveCount(12)
        ->and($questions->pluck('status')->unique()->all())->toBe(['published'])
        ->and($questions->pluck('translations_count')->unique()->all())->toBe([2])
        ->and($questions->pluck('theme')->unique()->count())->toBeGreaterThanOrEqual(4)
        ->and($questions->where('difficulty', 1)->count())->toBeGreaterThanOrEqual(2)
        ->and($questions->where('difficulty', 2)->count())->toBeGreaterThanOrEqual(3)
        ->and($questions->where('difficulty', 3)->count())->toBeGreaterThanOrEqual(2);
});
