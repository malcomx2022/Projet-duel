<?php

use App\Enums\AdminRole;
use App\Filament\Resources\QuestionImports\Pages\ManageQuestionImports;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Question;
use App\Models\QuestionImport;
use App\Services\QuestionBatchImporter;
use App\Services\QuestionWorkflow;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

// Lot 8, groupe B : module « Import en lot » de l'administration (docs/plans/lot-8.md).
// La commande questions:import, inchangée, reste testée dans QuestionImportTest.

const BI_VALID = 'Quelle ville abrite le Temple des Pythons ? | Ouidah; Abomey; Kétou; Savalou | 1 | Le temple fait face à la basilique. | Office de tourisme de Ouidah';

function biMember(AdminRole $role = AdminRole::Validator): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

function biImport(string $text, ?AdminUser $author = null, string $theme = 'heritage', ?string $event = 'vodun_days', int $difficulty = 1): QuestionImport
{
    return app(QuestionBatchImporter::class)->import($text, $theme, $event, $difficulty, $author ?? biMember());
}

// --- Droits ---

it('ouvre le module au valideur et à l\'administrateur seulement', function (AdminRole $role, int $status) {
    $this->actingAs(biMember($role), 'admin')->get('/admin/question-imports')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Validator, 200],
    [AdminRole::Sales, 403],
    [AdminRole::Support, 403],
]);

// --- Import ---

it('crée une ligne valide en brouillon, avec le thème, l\'événement et la difficulté du formulaire', function () {
    $this->actingAs($member = biMember(), 'admin');

    Livewire::test(ManageQuestionImports::class)
        ->callAction('import', ['lines' => BI_VALID, 'theme' => 'heritage', 'event' => 'vodun_days', 'difficulty' => 3])
        ->assertHasNoActionErrors()
        ->assertNotified('1 question(s) importée(s) en brouillon, 0 rejetée(s).');

    $import = QuestionImport::sole();
    $question = Question::sole();

    expect($question)->status->toBe('draft')->theme->toBe('heritage')->event->toBe('vodun_days')->difficulty->toBe(3)
        ->correct_index->toBe(0)->source->toBe('Office de tourisme de Ouidah')->author_id->toBe($member->id)
        ->import_id->toBe($import->id)->ref->toBe("import-{$import->id}-1")
        ->and($question->fr)->prompt->toBe('Quelle ville abrite le Temple des Pythons ?')
        ->answers->toBe(['Ouidah', 'Abomey', 'Kétou', 'Savalou'])->explanation->toBe('Le temple fait face à la basilique.')
        ->and($import)->admin_user_id->toBe($member->id)->lines_total->toBe(1)->created_count->toBe(1)->rejected_count->toBe(0)->errors->toBe([])
        // Une ligne au journal pour l'import, aucune par question.
        ->and(AuditLog::where('action', 'question.imported')->sole()->after)->toMatchArray(['import' => $import->id, 'created' => 1, 'rejected' => 0])
        ->and(AuditLog::where('action', 'question.created')->count())->toBe(0);
});

it('ne publie ni ne soumet rien, quel que soit le rôle qui importe', function (AdminRole $role) {
    biImport(BI_VALID."\nQuel lac borde Ganvié ? | Ahémé; Nokoué; Toho; Azili | 2 | Ganvié est bâti sur le lac Nokoué. | Mairie de Sô-Ava", biMember($role));

    expect(Question::pluck('status')->unique()->all())->toBe(['draft']);
})->with([AdminRole::Admin, AdminRole::Validator]);

it('rejette chaque ligne fautive avec son numéro et sa raison, et garde les autres', function (string $line, string $reason) {
    $import = biImport("{$line}\n\n".BI_VALID); // la ligne vide ne compte pas

    expect($import)->lines_total->toBe(2)->created_count->toBe(1)->rejected_count->toBe(1)
        ->and($import->errors)->toBe([['line' => 1, 'reason' => $reason, 'text' => $line]])
        ->and(Question::sole()->ref)->toBe("import-{$import->id}-2");
})->with([
    'trop peu de parties' => ['Énoncé ? | A; B; C; D | 1 | Explication.', 'il faut 5 parties séparées par « | »'],
    'trop de parties' => ['Énoncé ? | A; B; C; D | 1 | Explication. | Source | reste', 'il y a plus de 5 parties : un « | » de trop'],
    'énoncé vide' => ['| A; B; C; D | 1 | Explication. | Source', 'énoncé vide'],
    'trois réponses' => ['Énoncé ? | A; B; C | 1 | Explication. | Source', '3 réponse(s) au lieu de 4'],
    'réponses identiques' => ['Énoncé ? | A; B; a; D | 1 | Explication. | Source', 'deux réponses identiques'],
    'numéro hors de 1 à 4' => ['Énoncé ? | A; B; C; D | 7 | Explication. | Source', 'le numéro de la bonne réponse doit aller de 1 à 4'],
    'numéro qui n\'en est pas un' => ['Énoncé ? | A; B; C; D | deux | Explication. | Source', 'le numéro de la bonne réponse doit aller de 1 à 4'],
    'explication vide' => ['Énoncé ? | A; B; C; D | 1 |  | Source', 'explication vide'],
]);

it('rejette un énoncé déjà collé plus haut ou déjà dans la banque', function () {
    biImport(BI_VALID);

    $import = biImport("Autre énoncé ? | A; B; C; D | 1 | Explication. | Source\n".mb_strtoupper(BI_VALID)."\nAutre  énoncé ? | E; F; G; H | 2 | Explication. | Source");

    expect($import)->created_count->toBe(1)->rejected_count->toBe(2)
        ->and(array_column($import->errors, 'reason', 'line'))->toBe([2 => 'énoncé déjà présent dans la banque', 3 => 'énoncé déjà présent à la ligne 1'])
        ->and(Question::count())->toBe(2);
});

it('accepte une source vide en brouillon, et la refuse à la soumission', function (string $source) {
    biImport("Énoncé ? | A; B; C; D | 1 | Explication. | {$source}");
    $question = Question::sole();

    expect($question)->status->toBe('draft')->source->toBeNull()
        ->and(fn () => app(QuestionWorkflow::class)->submit($question))->toThrow(DomainException::class)
        ->and($question->refresh()->status)->toBe('draft');
})->with(['vide' => [''], 'à compléter' => ['À compléter'], 'à compléter plus tard' => ['à compléter (voir le musée)'], 'sans accent' => ['A completer'], 'un accent sur deux' => ['a compléter']]);

it('reconnaît un doublon écrit avec une espace insécable, et enregistre l\'énoncé normalisé', function () {
    biImport(str_replace(' ?', "\u{00A0}?", BI_VALID));
    expect(DB::table('question_translations')->sole()->prompt)->toBe('Quelle ville abrite le Temple des Pythons ?');

    // Une question saisie à la main garde ses espaces : la comparaison les normalise aussi en base.
    DB::table('question_translations')->update(['prompt' => "Quelle ville abrite  le Temple des Pythons\u{202F}?"]);
    $import = biImport(BI_VALID);

    expect($import)->created_count->toBe(0)
        ->and(array_column($import->errors, 'reason'))->toBe(['énoncé déjà présent dans la banque'])
        ->and(Question::count())->toBe(1);
});

it('refuse plus de 200 lignes, sans rien créer', function () {
    $this->actingAs(biMember(), 'admin');
    $lines = collect(range(1, 201))->map(fn (int $n) => "Énoncé {$n} ? | A; B; C; D | 1 | Explication. | Source")->implode("\n");

    Livewire::test(ManageQuestionImports::class)
        ->callAction('import', ['lines' => $lines, 'theme' => 'heritage', 'event' => null, 'difficulty' => 2])
        ->assertHasActionErrors(['lines']);

    expect(QuestionImport::count())->toBe(0)->and(Question::count())->toBe(0);
});

it('exige le texte, le thème et la difficulté', function () {
    $this->actingAs(biMember(), 'admin');

    Livewire::test(ManageQuestionImports::class)
        ->callAction('import', ['lines' => '', 'theme' => null, 'difficulty' => null])
        ->assertHasActionErrors(['lines', 'theme', 'difficulty']);
});

// --- Fichier Excel (canevas de contenu/questions/) ---

/** Un canevas rempli : une ligne d'Excel par entrée, dans l'ordre ; une entrée vide laisse la ligne vide. */
function biSheet(array $rows, string $sheet = 'Questions'): string
{
    $base = [
        'ref' => 'lot-001', 'theme' => 'Patrimoine', 'difficulte' => 3, 'evenement' => null, 'bonne_reponse' => 2, 'source' => 'Mairie de Sô-Ava',
        'fr_enonce' => 'Quel lac borde Ganvié ?', 'fr_reponse_1' => 'Ahémé', 'fr_reponse_2' => 'Nokoué', 'fr_reponse_3' => 'Toho', 'fr_reponse_4' => 'Azili',
        'fr_explication' => 'Ganvié est bâti sur le lac Nokoué.', 'remarques' => 'Suivi interne',
    ];
    $path = tempnam(sys_get_temp_dir(), 'lot').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->getCurrentSheet()->setName($sheet);
    $writer->addRow(Row::fromValues(array_keys($base)));
    foreach ($rows as $row) {
        $writer->addRow(Row::fromValues($row === [] ? array_fill(0, count($base), null) : array_values(array_replace($base, $row))));
    }
    $writer->close();

    return $path;
}

it('importe le canevas Excel depuis le compte du valideur : en brouillon, chaque ligne avec sa ref, son thème et son événement', function () {
    $this->actingAs($member = biMember(), 'admin');
    $path = biSheet([[], ['ref' => 'lot-002', 'theme' => 'Histoire', 'difficulte' => 1, 'evenement' => 'vodun_days', 'fr_enonce' => 'Autre énoncé ?']]);

    Livewire::test(ManageQuestionImports::class)
        ->callAction('import_file', ['file' => UploadedFile::fake()->createWithContent('mon-lot.xlsx', file_get_contents($path))])
        ->assertHasNoActionErrors()
        ->assertNotified('1 question(s) importée(s) en brouillon, 0 rejetée(s).');

    $import = QuestionImport::sole();
    expect(Question::sole())->status->toBe('draft')->ref->toBe('lot-002')->theme->toBe('history')->event->toBe('vodun_days')->difficulty->toBe(1)
        ->correct_index->toBe(1)->source->toBe('Mairie de Sô-Ava')->author_id->toBe($member->id)->import_id->toBe($import->id)
        ->and($import)->theme->toBeNull()->event->toBeNull()->difficulty->toBeNull()->lines_total->toBe(1)
        ->and(AuditLog::where('action', 'question.imported')->sole()->after)->toMatchArray(['file' => 'mon-lot.xlsx', 'created' => 1, 'rejected' => 0]);

    $this->get('/admin/question-imports')->assertOk()->assertSee(['Importer un fichier Excel', 'Selon la ligne']);
});

it('rejette les lignes fautives du fichier avec leur numéro dans Excel, et garde les autres', function () {
    biImport(BI_VALID);
    $path = biSheet([
        [], // ligne 2, vide
        [],
        ['ref' => 'lot-004', 'source' => 'À compléter'],
        ['ref' => 'lot-005'],
        ['ref' => 'lot-005', 'fr_enonce' => 'Autre énoncé ?'],
        ['ref' => 'lot-007', 'fr_enonce' => "Quel lac  borde Ganvié\u{00A0}?"],
        ['ref' => 'lot-008', 'fr_enonce' => 'Quelle ville abrite le Temple des Pythons ?'],
        ['ref' => 'lot-009', 'fr_enonce' => null],
        ['ref' => 'lot-010', 'theme' => 'Sport', 'fr_enonce' => 'Encore un ?'],
        ['ref' => null, 'fr_enonce' => 'Sans ref ?'],
    ]);

    $import = app(QuestionBatchImporter::class)->importFile($path, 'lot.xlsx', biMember());
    $reasons = array_column($import->errors, 'reason', 'line');

    expect($import)->lines_total->toBe(8)->created_count->toBe(1)->rejected_count->toBe(7)
        ->and(array_keys($reasons))->toBe([4, 6, 7, 8, 9, 10, 11])
        ->and($reasons[6])->toBe('référence déjà présente à la ligne 5')
        ->and($reasons[7])->toBe('énoncé déjà présent à la ligne 5')
        ->and($reasons[8])->toBe('énoncé déjà présent dans la banque')
        ->and($import->questions()->sole()->ref)->toBe('lot-005');
});

it('ne recrée ni ne modifie une question déjà importée, même supprimée', function () {
    $path = biSheet([['ref' => 'lot-001']]);
    $importer = app(QuestionBatchImporter::class);
    $importer->importFile($path, 'lot.xlsx', biMember());
    Question::sole()->delete();

    $again = $importer->importFile($path, 'lot.xlsx', biMember());

    expect($again)->created_count->toBe(0)
        ->and(array_column($again->errors, 'reason'))->toBe(['référence déjà présente dans la banque'])
        ->and(Question::withTrashed()->count())->toBe(1);
});

it('refuse un fichier illisible, sans feuille « Questions », vide ou trop long, sans rien créer', function (Closure $path, string $message) {
    expect(fn () => app(QuestionBatchImporter::class)->importFile($path(), 'lot.xlsx', biMember()))->toThrow(ValidationException::class, $message)
        ->and(QuestionImport::count())->toBe(0)->and(Question::count())->toBe(0);
})->with([
    'illisible' => [function () {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'lot').'.xlsx', 'pas un classeur');

        return $path;
    }, 'Ce fichier ne se lit pas'],
    'autre feuille' => [fn () => biSheet([['ref' => 'lot-001']], 'Feuil1'), 'introuvable'],
    'vide' => [fn () => biSheet([]), 'Aucune question'],
    'trop long' => [fn () => biSheet(array_map(fn (int $n) => ['ref' => "lot-{$n}"], range(1, 501))), 'Pas plus de 500 lignes'],
]);

it('dit au membre qu\'un fichier ne se lit pas, et n\'accepte qu\'un .xlsx', function () {
    $this->actingAs(biMember(), 'admin');

    Livewire::test(ManageQuestionImports::class)
        ->callAction('import_file', ['file' => UploadedFile::fake()->createWithContent('lot.xlsx', file_get_contents(biSheet([], 'Feuil1')))])
        ->assertNotified('Feuille « Questions » introuvable dans le canevas.');
    Livewire::test(ManageQuestionImports::class)
        ->callAction('import_file', ['file' => UploadedFile::fake()->create('lot.pdf', 10, 'application/pdf')])
        ->assertHasActionErrors(['file']);

    expect(QuestionImport::count())->toBe(0);
});

// --- Rapport gardé ---

it('garde le rapport de chaque import, relu plus tard', function () {
    $this->actingAs($member = biMember(), 'admin');
    $import = biImport(BI_VALID."\nSur quel fleuve ? | Ouémé; Mono; Pendjari; Niger | 7 | Explication. | À compléter", $member, event: null);

    $this->get('/admin/question-imports')
        ->assertSeeInOrder(['Import en lot', 'Contrôler et importer en brouillon', 'Date', 'Auteur', 'Thème', 'Événement', 'Lignes', 'Créées', 'Rejetées'])
        ->assertSee([$member->name, 'Patrimoine', 'Permanent', 'Voir le rapport', 'Voir les brouillons']);

    expect($import->refresh()->errors)->toBe([[
        'line' => 2, 'reason' => 'le numéro de la bonne réponse doit aller de 1 à 4',
        'text' => 'Sur quel fleuve ? | Ouémé; Mono; Pendjari; Niger | 7 | Explication. | À compléter',
    ]]);

    // Le rapport s'ouvre sans erreur et porte le bilan de l'import ; son contenu se lit dans errors, ci-dessus.
    $page = Livewire::test(ManageQuestionImports::class);
    $page->mountAction(TestAction::make('report')->table($import))->assertHasNoActionErrors();
    expect($page->instance()->getTable()->getAction('report')->record($import)->getModalHeading())
        ->toBe('1 question(s) importée(s) en brouillon, 1 rejetée(s).');
});

it('ne propose le rapport que s\'il y a des rejets, et les brouillons que s\'il y en a', function () {
    $this->actingAs(biMember(), 'admin');
    biImport(BI_VALID);

    $this->get('/admin/question-imports')->assertSee('Voir les brouillons')->assertDontSee('Voir le rapport');
});

it('filtre les questions sur un import', function () {
    $this->actingAs(biMember(), 'admin');
    $first = biImport(BI_VALID);
    biImport('Quel lac borde Ganvié ? | Ahémé; Nokoué; Toho; Azili | 2 | Ganvié est bâti sur le lac Nokoué. | Mairie de Sô-Ava');

    $this->get("/admin/questions?filters[import_id][value]={$first->id}")
        ->assertSee('Quelle ville abrite le Temple des Pythons ?')
        ->assertDontSee('Quel lac borde Ganvié ?');
});

// --- Règle 4 : l'auteur ne valide pas ses propres questions ---

it('ne laisse pas le valideur qui importe valider ses questions : un autre membre les relit', function () {
    $author = biMember();
    biImport(BI_VALID, $author);
    $question = Question::sole();
    app(QuestionWorkflow::class)->submit($question);

    expect($author->can('validate', $question->refresh()))->toBeFalse()
        ->and(biMember()->can('validate', $question))->toBeTrue()
        ->and(biMember(AdminRole::Admin)->can('validate', $question))->toBeTrue();
});
