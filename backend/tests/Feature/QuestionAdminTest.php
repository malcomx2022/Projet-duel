<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Questions\Pages\ManageQuestions;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Question;
use App\Services\QuestionWorkflow;
use App\Services\Settings;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

// Lot 3, groupe B : module « Questions » de l'administration (docs/plans/lot-3.md).

beforeEach(fn () => $this->seed());

function qaMember(AdminRole $role = AdminRole::Validator): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

// Saisie valide du formulaire ; $overrides en notation pointée (« fr.prompt »).
function qaData(array $overrides = []): array
{
    $data = [
        'fr' => [
            'prompt' => 'Quelle est la capitale officielle du Bénin ?',
            'answers' => ['Cotonou', 'Porto-Novo', 'Abomey', 'Parakou'],
            'explanation' => 'Porto-Novo est la capitale officielle.',
        ],
        'en' => ['prompt' => null, 'answers' => [null, null, null, null], 'explanation' => null],
        'correct_number' => 2,
        'theme' => 'geography',
        'event' => null,
        'difficulty' => 1,
        'source' => 'Constitution du Bénin',
    ];

    foreach ($overrides as $key => $value) {
        data_set($data, $key, $value);
    }

    return $data;
}

// Question en français, d'un autre auteur que le membre connecté sauf mention contraire.
function qaQuestion(string $status, array $attributes = []): Question
{
    return Question::factory()->translated('fr')->create(['status' => $status] + $attributes);
}

// --- Droits ---

it('ouvre le module au valideur et à l\'administrateur seulement', function (AdminRole $role, int $status) {
    $this->actingAs(qaMember($role), 'admin')->get('/admin/questions')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Validator, 200],
    [AdminRole::Sales, 403],
    [AdminRole::Support, 403],
]);

// --- B1 : liste ---

it('affiche les colonnes et les libellés de la démo', function () {
    qaQuestion('published', ['theme' => 'history', 'event' => 'vodun_days']);
    qaQuestion('draft', ['theme' => 'geography']);

    $this->actingAs(qaMember(), 'admin')
        ->get('/admin/questions')
        ->assertSeeInOrder(['Questions', 'Nouvelle question', 'Énoncé', 'Thème', 'Événement', 'Diff.', 'Réussite', 'Anglais', 'Statut'])
        ->assertSee(['Histoire', 'Géographie', 'Vodun Days', 'Permanent', 'Publiée', 'Brouillon']);
});

it('filtre par statut et cherche dans l\'énoncé', function () {
    $this->actingAs(qaMember(), 'admin');
    $draft = qaQuestion('draft');
    $published = qaQuestion('published');
    $published->fr->update(['prompt' => 'Quel roi a pour emblème le requin ?']);

    Livewire::test(ManageQuestions::class)
        ->filterTable('status', 'published')
        ->assertCanSeeTableRecords([$published])
        ->assertCanNotSeeTableRecords([$draft])
        ->removeTableFilter('status')
        ->searchTable('requin')
        ->assertCanSeeTableRecords([$published])
        ->assertCanNotSeeTableRecords([$draft]);
});

// --- B2 : formulaire ---

it('crée une question au statut Brouillon, au nom du membre connecté', function () {
    $this->actingAs($member = qaMember(), 'admin');

    Livewire::test(ManageQuestions::class)->callAction('create', qaData())->assertHasNoActionErrors();

    $question = Question::with('translations')->sole();
    expect($question->status)->toBe('draft')
        ->and($question->author_id)->toBe($member->id)
        ->and($question->only(['theme', 'event', 'difficulty', 'correct_index', 'source']))->toBe([
            'theme' => 'geography', 'event' => null, 'difficulty' => 1, 'correct_index' => 1, 'source' => 'Constitution du Bénin',
        ])
        ->and($question->translations)->toHaveCount(1)
        ->and($question->fr->answers)->toBe(['Cotonou', 'Porto-Novo', 'Abomey', 'Parakou'])
        ->and($question->fr->explanation)->toBe('Porto-Novo est la capitale officielle.');
});

it('enregistre l\'anglais quand il est saisi dans le même formulaire', function () {
    $this->actingAs(qaMember(), 'admin');

    Livewire::test(ManageQuestions::class)
        ->callAction('create', qaData([
            'en.prompt' => 'What is the official capital of Benin?',
            'en.answers' => ['Cotonou', 'Porto-Novo', 'Abomey', 'Parakou'],
        ]))
        ->assertHasNoActionErrors();

    expect(Question::sole()->en->prompt)->toBe('What is the official capital of Benin?');
});

it('refuse une saisie invalide', function (array $overrides, string $field) {
    $this->actingAs(qaMember(), 'admin');

    Livewire::test(ManageQuestions::class)
        ->callAction('create', qaData($overrides))
        ->assertHasActionErrors([$field]);

    expect(Question::count())->toBe(0);
})->with([
    'énoncé absent' => [['fr.prompt' => ''], 'fr.prompt'],
    'une réponse manquante' => [['fr.answers.2' => ''], 'fr.answers.2'],
    'bonne réponse hors de 1 à 4' => [['correct_number' => 5], 'correct_number'],
    'difficulté hors de 1 à 3' => [['difficulty' => 4], 'difficulty'],
    'thème inconnu' => [['theme' => 'sorcellerie'], 'theme'],
    'événement inconnu' => [['event' => 'inconnu'], 'event'],
    'énoncé anglais sans ses réponses' => [['en.prompt' => 'What?'], 'en.answers.0'],
    // Comme les deux imports : la casse et les espaces ne rendent pas deux réponses différentes (revue du 12 décembre).
    'deux réponses identiques' => [['fr.answers.3' => ' cotonou '], 'fr.answers.3'],
    'deux réponses anglaises identiques' => [['en.prompt' => 'What?', 'en.answers' => ['A', 'B', 'C', 'b']], 'en.answers.3'],
]);

it('modifie les textes et retire l\'anglais quand son énoncé est vidé', function () {
    $this->actingAs(qaMember(), 'admin');
    $question = Question::factory()->translated('fr', 'en')->create();

    Livewire::test(ManageQuestions::class)
        ->callAction(TestAction::make('edit')->table($question), qaData(['fr.prompt' => 'Nouvel énoncé ?']))
        ->assertHasNoActionErrors();

    $question->refresh();
    expect($question->fr->prompt)->toBe('Nouvel énoncé ?')
        ->and($question->en)->toBeNull()
        ->and($question->correct_index)->toBe(1)
        ->and(AuditLog::where('action', 'question_translation.updated')->count())->toBe(1)
        ->and(AuditLog::where('action', 'question_translation.deleted')->count())->toBe(1);
});

it('préremplit le formulaire de modification avec les textes en base', function () {
    $this->actingAs(qaMember(), 'admin');
    $question = qaQuestion('draft', ['correct_index' => 3]);

    Livewire::test(ManageQuestions::class)
        ->mountAction(TestAction::make('edit')->table($question))
        ->assertSchemaStateSet(['fr.prompt' => $question->fr->prompt, 'correct_number' => 4, 'en.prompt' => null]);
});

// --- B3 : statuts ---

it('ne soumet pas une question sans source', function (?string $source) {
    $this->actingAs(qaMember(), 'admin');
    $question = qaQuestion('draft', ['source' => $source]);

    Livewire::test(ManageQuestions::class)
        ->callAction(TestAction::make('submit')->table($question))
        ->assertNotified('Ajoutez une source avant de soumettre ou de publier cette question.');

    expect($question->refresh()->status)->toBe('draft');
})->with(['source vide' => [null], 'source à compléter' => ['À compléter'], 'source à compléter, sans accent' => ['A completer']]);

it('soumet un brouillon sourcé, et le journal garde le changement de statut', function () {
    $this->actingAs($member = qaMember(), 'admin');
    $question = qaQuestion('draft');

    Livewire::test(ManageQuestions::class)->callAction(TestAction::make('submit')->table($question))->assertNotified();

    $log = AuditLog::where('action', 'question.updated')->sole();
    expect($question->refresh()->status)->toBe('pending')
        ->and($log->actor_id)->toBe((string) $member->id)
        ->and($log->before)->toBe(['status' => 'draft'])
        ->and($log->after)->toBe(['status' => 'pending']);
});

it('ne laisse pas l\'auteur valider sa propre question', function (AdminRole $role) {
    $this->actingAs($author = qaMember($role), 'admin');
    $question = qaQuestion('pending', ['author_id' => $author->id]);

    Livewire::test(ManageQuestions::class)->assertActionHidden(TestAction::make('validate')->table($question));

    expect($author->can('validate', $question))->toBeFalse();
})->with([AdminRole::Validator, AdminRole::Admin]);

it('publie la question validée par un autre membre', function (AdminRole $role) {
    $this->actingAs($validator = qaMember($role), 'admin');
    $question = qaQuestion('pending');

    Livewire::test(ManageQuestions::class)->callAction(TestAction::make('validate')->table($question))->assertNotified();

    $question->refresh();
    expect($question->status)->toBe('published')
        ->and($question->validated_by)->toBe($validator->id)
        ->and($question->validated_at)->not->toBeNull();
})->with([AdminRole::Validator, AdminRole::Admin]);

it('ne publie pas une question arrivée sans source', function () {
    $this->actingAs(qaMember(), 'admin');
    $question = qaQuestion('pending', ['source' => null]);

    Livewire::test(ManageQuestions::class)->callAction(TestAction::make('validate')->table($question));

    expect($question->refresh()->status)->toBe('pending');
});

it('fait passer la question d\'un statut à l\'autre', function (string $from, string $action, string $to) {
    $this->actingAs(qaMember(), 'admin');
    $question = qaQuestion($from);

    Livewire::test(ManageQuestions::class)->callAction(TestAction::make($action)->table($question))->assertNotified();

    expect($question->refresh()->status)->toBe($to);
})->with([
    'Rejeter' => ['pending', 'reject', 'draft'],
    'Retirer' => ['published', 'retire', 'retired'],
    'Resoumettre' => ['retired', 'submit', 'pending'],
]);

it('ne propose que les actions du statut', function (string $status, array $visible) {
    $this->actingAs(qaMember(), 'admin');
    $question = qaQuestion($status);
    $page = Livewire::test(ManageQuestions::class);

    foreach (['edit', 'submit', 'validate', 'reject', 'retire'] as $action) {
        in_array($action, $visible, true)
            ? $page->assertActionVisible(TestAction::make($action)->table($question))
            : $page->assertActionHidden(TestAction::make($action)->table($question));
    }

    $page->assertActionDoesNotExist(TestAction::make('delete')->table($question));
})->with([
    'Brouillon' => ['draft', ['edit', 'submit']],
    'À valider' => ['pending', ['edit', 'validate', 'reject']],
    // B5 : une question publiée ne se modifie pas, il faut la retirer d'abord
    'Publiée' => ['published', ['retire']],
    'Retirée' => ['retired', ['edit', 'submit']],
]);

// --- Corrections de la relecture ---

it('renvoie en brouillon une question « À valider » que l\'on modifie', function () {
    // Sans cela, un membre réécrirait la question d'un autre puis la publierait lui-même : une seule personne
    // aurait rédigé et validé ce qui part en jeu.
    $this->actingAs($member = qaMember(), 'admin');
    $question = qaQuestion('pending');

    Livewire::test(ManageQuestions::class)
        ->callAction(TestAction::make('edit')->table($question), qaData(['fr.prompt' => 'Énoncé réécrit ?']))
        ->assertHasNoActionErrors()
        ->assertActionHidden(TestAction::make('validate')->table($question));

    expect($question->refresh()->status)->toBe('draft')
        ->and($member->can('validate', $question))->toBeFalse();
});

it('garde son statut à un brouillon ou à une question retirée que l\'on modifie', function (string $status) {
    $this->actingAs(qaMember(), 'admin');
    $question = qaQuestion($status);

    Livewire::test(ManageQuestions::class)->callAction(TestAction::make('edit')->table($question), qaData());

    expect($question->refresh()->status)->toBe($status);
})->with(['draft', 'retired']);

it('refuse une étape quand la question a changé de statut entre-temps', function (string $status, string $step) {
    $question = qaQuestion($status);
    $workflow = app(QuestionWorkflow::class);

    expect(fn () => $step === 'publish' ? $workflow->publish($question, qaMember()) : $workflow->{$step}($question))
        ->toThrow(DomainException::class);
    expect($question->refresh()->status)->toBe($status);
})->with([
    'soumettre une question déjà publiée' => ['published', 'submit'],
    'publier un brouillon' => ['draft', 'publish'],
    'publier une question retirée' => ['retired', 'publish'],
    'rejeter une question publiée' => ['published', 'reject'],
    'retirer un brouillon' => ['draft', 'retire'],
]);

it('écrit « Pas encore jouée » pour une question sans partie, comme la démo', function () {
    qaQuestion('published');

    $this->actingAs(qaMember(), 'admin')->get('/admin/questions')->assertSee('Pas encore jouée');
});

it('nomme « Resoumettre » la soumission d\'une question retirée', function () {
    qaQuestion('retired');

    $this->actingAs(qaMember(), 'admin')->get('/admin/questions')->assertSee('Resoumettre');
});

// --- B4 : taux de réussite et alerte ---

it('calcule le taux de réussite et l\'alerte d\'après les réglages', function (array $attributes, ?int $rate, bool $toRetire) {
    $question = Question::factory()->create($attributes + ['status' => 'published']);

    expect($question->successRate())->toBe($rate)->and($question->toRetire())->toBe($toRetire);
})->with([
    'pas assez de parties' => [['plays_count' => 29, 'correct_count' => 29], null, false],
    'jamais jouée' => [['plays_count' => 0, 'correct_count' => 0], null, false],
    'trop facile' => [['plays_count' => 100, 'correct_count' => 97], 97, true],
    'trop difficile' => [['plays_count' => 100, 'correct_count' => 8], 8, true],
    'au seuil haut, sans le dépasser' => [['plays_count' => 100, 'correct_count' => 95], 95, false],
    'au seuil bas' => [['plays_count' => 100, 'correct_count' => 10], 10, false],
    'dans la norme' => [['plays_count' => 30, 'correct_count' => 16], 53, false],
    'hors du jeu : pas d\'alerte' => [['plays_count' => 100, 'correct_count' => 97, 'status' => 'retired'], 97, false],
]);

it('lit les seuils dans les réglages', function () {
    $question = Question::factory()->published()->create(['plays_count' => 10, 'correct_count' => 9]);
    expect($question->successRate())->toBeNull();

    app(Settings::class)->set('quality.min_plays', 10);
    app(Settings::class)->set('quality.rate_high', 85);

    expect($question->successRate())->toBe(90)->and($question->toRetire())->toBeTrue();
});

it('signale « À retirer » dans la liste', function () {
    qaQuestion('published', ['plays_count' => 100, 'correct_count' => 97]);

    $this->actingAs(qaMember(), 'admin')->get('/admin/questions')->assertSee(['97 %', 'À retirer']);
});

it('n\'affiche ni taux ni alerte sous le nombre minimal de parties', function () {
    qaQuestion('published', ['plays_count' => 5, 'correct_count' => 5]);

    $this->actingAs(qaMember(), 'admin')->get('/admin/questions')->assertDontSee(['100 %', 'À retirer']);
});
