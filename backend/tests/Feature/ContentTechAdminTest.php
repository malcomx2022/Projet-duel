<?php

use App\Enums\AdminRole;
use App\Filament\Pages\ManageIntegrations;
use App\Filament\Pages\ManageTranslations;
use App\Filament\Pages\ViewLeagues;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Player;
use App\Models\Question;
use App\Models\Season;
use App\Services\Integrations;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

// Modules Traductions, Ligues et Intégrations de demo/admin/index.html.

function ctMember(AdminRole $role = AdminRole::Admin): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

// --- Droits : Traductions au valideur et à l'admin ; Ligues et Intégrations à l'admin seul ---

it('ouvre chaque module aux seuls rôles prévus', function (string $url, array $allowed, AdminRole $role) {
    $response = $this->actingAs(ctMember($role), 'admin')->get($url);
    in_array($role, $allowed, true) ? $response->assertOk() : $response->assertForbidden();
})->with([
    'Traductions' => ['/admin/translations', [AdminRole::Admin, AdminRole::Validator]],
    'Ligues' => ['/admin/leagues', [AdminRole::Admin]],
    'Intégrations' => ['/admin/integrations', [AdminRole::Admin]],
])->with(AdminRole::cases());

// --- Traductions ---

it('liste les questions actives sans anglais et calcule la couverture', function () {
    Question::factory()->published()->translated('fr', 'en')->create();
    $missing = Question::factory()->published()->translated('fr')->create();
    Question::factory()->state(['status' => 'pending'])->translated('fr')->create();
    Question::factory()->translated('fr')->create(); // brouillon : hors couverture

    $this->actingAs(ctMember(AdminRole::Validator), 'admin');

    Livewire::test(ManageTranslations::class)
        ->assertSee('100 % · 3 questions')
        ->assertSee('33 % · 1 traduites, 2 à traduire')
        ->assertCanSeeTableRecords([$missing])
        ->assertCountTableRecords(2);
});

it('ajoute la traduction anglaise d\'une question publiée, notée et journalisée', function () {
    $question = Question::factory()->published()->translated('fr')->create();
    $this->actingAs($member = ctMember(AdminRole::Validator), 'admin');

    Livewire::test(ManageTranslations::class)
        ->callAction(TestAction::make('translate')->table($question), [
            'prompt' => 'What is the official capital of Benin?',
            'answers' => ['Cotonou', 'Porto-Novo', 'Abomey', 'Parakou'],
            'explanation' => 'Porto-Novo is the official capital.',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified('Traduction anglaise enregistrée.');

    $en = $question->fresh()->en;
    expect($en->prompt)->toBe('What is the official capital of Benin?')
        ->and($en->answers)->toBe(['Cotonou', 'Porto-Novo', 'Abomey', 'Parakou'])
        ->and($en->reviewed_by)->toBe($member->id)
        ->and($question->fresh()->status)->toBe('published')
        ->and(AuditLog::where('action', 'question_translation.created')->where('actor_id', $member->id)->exists())->toBeTrue();
});

it('refuse deux réponses identiques, comme les imports', function () {
    $question = Question::factory()->published()->translated('fr')->create();
    $this->actingAs(ctMember(), 'admin');

    Livewire::test(ManageTranslations::class)
        ->callAction(TestAction::make('translate')->table($question), ['prompt' => 'Which?', 'answers' => ['Lake', 'River', 'lake ', 'Sea']])
        ->assertHasFormErrors(['answers.2']);

    expect($question->fresh()->en)->toBeNull();
});

it('exige l\'énoncé et les quatre réponses', function () {
    $question = Question::factory()->published()->translated('fr')->create();
    $this->actingAs(ctMember(), 'admin');

    Livewire::test(ManageTranslations::class)
        ->callAction(TestAction::make('translate')->table($question), ['prompt' => '', 'answers' => ['A', '', 'C', 'D']])
        ->assertHasFormErrors(['prompt' => 'required', 'answers.1' => 'required']);

    expect($question->fresh()->en)->toBeNull();
});

// --- Ligues ---

it('classe les villes et la diaspora de la saison active, avec la part du premier', function () {
    $season = Season::forceCreate(['name' => 'Saison test', 'starts_on' => '2026-12-01', 'ends_on' => '2027-01-31', 'status' => 'active']);
    foreach (['Cotonou' => 400, 'Paris' => 100] as $city => $points) {
        DB::table('city_scores')->insert(['season_id' => $season->id, 'city' => $city, 'points' => $points, 'created_at' => now(), 'updated_at' => now()]);
    }
    Player::factory()->count(2)->create(['city' => 'Paris']);

    $this->actingAs(ctMember(), 'admin');
    $rows = ViewLeagues::rows();

    expect(array_slice(array_keys($rows), 0, 2))->toBe(['Cotonou', 'Paris'])
        ->and($rows['Paris'])->toMatchArray(['rank' => 2, 'kind' => 'diaspora', 'players' => 2, 'points' => 100, 'share' => 25])
        ->and($rows)->toHaveCount(count(config('duel.cities')));

    $this->get('/admin/leagues')->assertOk()->assertSee('Saison : Saison test.')->assertSee('Clore la saison et remettre à zéro');
});

// --- Intégrations ---

it('montre les services sans configuration comme non configurés, sans clé à l\'écran', function () {
    config(['sms.driver' => 'log', 'payments.driver' => 'fake', 'services.posthog.key' => null, 'mail.default' => 'log']);

    $this->actingAs(ctMember(), 'admin')->get('/admin/integrations')
        ->assertOk()
        ->assertSeeInOrder(['Service', 'Usage', 'Mode', 'Dernier test', 'État'])
        ->assertSee('Fournisseur de SMS')
        ->assertSee('Non configuré')
        ->assertSee('Tester la connexion');
});

it('teste textbee sans rien envoyer, garde le résultat et l\'écrit au journal', function () {
    config(['sms.driver' => 'textbee', 'sms.textbee.api_key' => 'cle-de-test', 'sms.textbee.base_url' => 'https://api.textbee.dev/api/v1']);
    Http::fake(['api.textbee.dev/*' => Http::response(['data' => []])]);
    $this->actingAs(ctMember(), 'admin');

    Livewire::test(ManageIntegrations::class)
        ->callAction(TestAction::make('test')->table('sms'))
        ->assertNotified('Fournisseur de SMS : connexion réussie.');

    Http::assertSent(fn ($request) => $request->method() === 'GET'
        && $request->url() === 'https://api.textbee.dev/api/v1/gateway/devices'
        && $request->header('x-api-key') === ['cle-de-test']);
    expect(collect(app(Integrations::class)->rows())->firstWhere('key', 'sms')['state'])->toBe('ok')
        ->and(AuditLog::where('action', 'integration.tested')->first()->after)->toEqualCanonicalizing(['service' => 'sms', 'ok' => true]);
});

it('marque l\'intégration en erreur quand le fournisseur refuse la clé', function () {
    config(['sms.driver' => 'textbee', 'sms.textbee.api_key' => 'mauvaise']);
    Http::fake(['*' => Http::response(['error' => 'Unauthorized'], 401)]);
    $this->actingAs(ctMember(), 'admin');

    Livewire::test(ManageIntegrations::class)
        ->callAction(TestAction::make('test')->table('sms'))
        ->assertNotified('Fournisseur de SMS : la connexion a échoué.');

    expect(collect(app(Integrations::class)->rows())->firstWhere('key', 'sms')['state'])->toBe('error');
});
