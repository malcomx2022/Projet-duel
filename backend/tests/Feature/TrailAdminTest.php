<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Trails\Pages\ManageTrails;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Creator;
use App\Models\Payment;
use App\Models\Trail;
use App\Models\TrailPurchase;
use App\Models\TrailStep;
use App\Services\TrailAdmin;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

// Lot 6, groupe D : module « Parcours » de l'administration (docs/plans/lot-6.md).
// Les aides trailsOn(), soldTrail(), trailPlayer(), buyTrail(), settleTrail() et readTrails() sont dans TrailApiTest.

function trMember(AdminRole $role = AdminRole::Sales): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

function trPage(AdminRole $role = AdminRole::Sales): Testable
{
    test()->actingAs(trMember($role), 'admin');

    return Livewire::test(ManageTrails::class);
}

function trData(array $overrides = []): array
{
    return $overrides + [
        'fr' => ['name' => 'Parcours exemple A', 'summary' => 'Six étapes à pied.'],
        'en' => ['name' => null, 'summary' => null],
        'type' => 'self_guided', 'theme' => 'history', 'icon' => 'porte',
        'price_xof' => 2000, 'price_eur' => 10, 'creator_id' => null, 'creator_share_percent' => 0,
    ];
}

/** Une étape telle que le formulaire « Étapes » l'envoie. */
function trStep(string $title, array $overrides = []): array
{
    return $overrides + [
        'id' => null, 'fr' => ['title' => $title, 'story' => 'Récit.', 'riddle' => 'Énigme ?'],
        'en' => ['title' => null, 'story' => null, 'riddle' => null],
        'answer' => 'réponse', 'card_id' => null, 'regenerate' => false,
    ];
}

/** Parcours en brouillon avec deux étapes complètes. */
function trReady(array $attributes = []): Trail
{
    $trail = Trail::factory()->create($attributes);
    app(TrailAdmin::class)->saveSteps($trail, [trStep('Départ'), trStep('Arrivée')]);

    return $trail->refresh();
}

/** Un joueur possède ce parcours. */
function trOwned(Trail $trail, array $attributes = []): TrailPurchase
{
    return TrailPurchase::factory()->create(['trail_id' => $trail->id, 'status' => TrailPurchase::ACTIVE] + $attributes);
}

// --- Droits ---

it('ouvre le module au commercial et à l\'administrateur seulement', function (AdminRole $role, int $status) {
    $this->actingAs(trMember($role), 'admin')->get('/admin/trails')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Sales, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Support, 403],
]);

it('ne supprime aucun parcours', function () {
    $trail = Trail::factory()->create();

    trPage(AdminRole::Admin)->assertActionDoesNotExist(TestAction::make('delete')->table($trail));
});

// --- Liste ---

it('affiche les colonnes et les libellés de la démo, les ventes et la part due', function () {
    $creator = Creator::factory()->create(['name' => 'Guide exemple']);
    $trail = Trail::factory()->published()->create(['creator_id' => $creator->id, 'creator_share_percent' => 30]);
    trOwned($trail, ['creator_id' => $creator->id, 'creator_amount' => 600]);
    trOwned($trail, ['creator_id' => $creator->id, 'creator_amount' => 600, 'status' => TrailPurchase::COMPLETED]);
    TrailPurchase::factory()->create(['trail_id' => $trail->id]); // en attente : ni vente ni part
    TrailPurchase::factory()->create(['trail_id' => $trail->id, 'status' => TrailPurchase::REVOKED, 'creator_amount' => 0]);
    Trail::factory()->create(['type' => 'remote_kids', 'price_xof' => 3300, 'price_eur' => 5]);

    $this->actingAs(trMember(), 'admin')
        ->get('/admin/trails')
        ->assertSeeInOrder(['Parcours', 'Nouveau parcours', 'Type', 'Prix', 'Prix €', 'Ventes', 'Créateur', 'Part %', 'Dû au créateur', 'Statut'])
        ->assertSee([
            'Catalogue des parcours, prix, ventes et part reversée aux créateurs locaux.',
            'Parcours de test', 'Sur place autoguidé', 'À distance, 8 à 14 ans', '2 000 FCFA', '3 300 FCFA',
            'Guide exemple', '1 200 FCFA', 'Publié', 'Brouillon', 'Publier', 'Dépublier', 'Étapes',
        ]);
});

// --- Fiche ---

it('crée un parcours en brouillon, dans l\'édition, avec son nom français', function () {
    trPage()->callAction('create', trData())->assertHasNoActionErrors();

    $trail = Trail::sole();
    expect($trail->only(['type', 'theme', 'icon', 'price_xof', 'price_eur', 'creator_share_percent', 'country', 'status']))->toBe([
        'type' => 'self_guided', 'theme' => 'history', 'icon' => 'porte', 'price_xof' => 2000, 'price_eur' => 10,
        'creator_share_percent' => 0, 'country' => 'BJ', 'status' => 'draft',
    ])
        ->and($trail->translations()->pluck('name', 'locale')->all())->toBe(['fr' => 'Parcours exemple A']);
});

it('refuse un parcours invalide', function (array $overrides, string $field) {
    trPage()->callAction('create', trData($overrides))->assertHasActionErrors([$field]);

    expect(Trail::count())->toBe(0);
})->with([
    'sans nom' => [['fr' => ['name' => '', 'summary' => null]], 'fr.name'],
    'sans type' => [['type' => null], 'type'],
    'prix négatif' => [['price_xof' => -1], 'price_xof'],
    'prix à virgule' => [['price_xof' => '19.5'], 'price_xof'],
    'part au-delà de 100' => [['creator_share_percent' => 101], 'creator_share_percent'],
    'part sans créateur' => [['creator_share_percent' => 30], 'creator_id'],
]);

it('modifie un parcours, ajoute puis retire sa traduction anglaise', function () {
    $trail = Trail::factory()->create();
    $creator = Creator::factory()->create();
    $page = trPage();

    $page->callAction(TestAction::make('edit')->table($trail), [
        'price_xof' => 2500, 'creator_id' => $creator->id, 'creator_share_percent' => 30, 'en' => ['name' => 'Sample trail', 'summary' => null],
    ])->assertHasNoActionErrors();

    expect($trail->refresh())->price_xof->toBe(2500)->creator_id->toBe($creator->id)->creator_share_percent->toBe(30)
        ->and($trail->translations()->pluck('name', 'locale')->all())->toEqualCanonicalizing(['fr' => 'Parcours de test', 'en' => 'Sample trail']);

    $page->callAction(TestAction::make('edit')->table($trail), ['en' => ['name' => '', 'summary' => null]])->assertHasNoActionErrors();
    expect($trail->translations()->pluck('locale')->all())->toBe(['fr']);
});

// --- Étapes ---

it('enregistre les étapes depuis la fenêtre « Étapes », avec un code tiré par le serveur', function () {
    $this->seed(); // les cartes
    $trail = Trail::factory()->create();

    trPage()->callAction(TestAction::make('steps')->table($trail), ['steps' => [trStep('Départ'), trStep('Arrivée', ['card_id' => DB::table('cards')->value('id')])]])
        ->assertHasNoActionErrors()
        ->assertNotified('Étapes enregistrées');

    $steps = $trail->steps()->with('fr')->get();
    expect($steps->pluck('fr.title', 'position')->all())->toBe([1 => 'Départ', 2 => 'Arrivée'])
        ->and($steps[0]->qr_code)->toMatch('/^[A-Z0-9]{12}$/')
        ->and($steps[1]->qr_code)->not->toBe($steps[0]->qr_code)
        ->and($steps[1]->card_id)->not->toBeNull();
});

it('corrige, réordonne et retire des étapes tant que personne ne possède le parcours', function () {
    $trail = trReady();
    [$first, $second] = $trail->steps()->get()->all();

    app(TrailAdmin::class)->saveSteps($trail, [
        trStep('Arrivée corrigée', ['id' => $second->id]),
        trStep('Nouvelle'),
    ]);

    $steps = $trail->steps()->with('fr')->get();
    expect($steps->pluck('fr.title', 'position')->all())->toBe([1 => 'Arrivée corrigée', 2 => 'Nouvelle'])
        ->and($steps[0]->id)->toBe($second->id)
        ->and($steps[0]->qr_code)->toBe($second->qr_code) // le code ne change pas sans le demander
        ->and(TrailStep::find($first->id))->toBeNull()
        ->and(AuditLog::where('action', 'trail.steps_reordered')->count())->toBe(1);
});

it('remplace le code du QR à la demande', function () {
    $trail = trReady();
    $step = $trail->steps()->first();

    app(TrailAdmin::class)->saveSteps($trail, [
        trStep('Départ', ['id' => $step->id, 'regenerate' => true]),
        trStep('Arrivée', ['id' => $trail->steps()->get()[1]->id]),
    ]);

    expect($step->fresh()->qr_code)->not->toBe($step->qr_code)->toMatch('/^[A-Z0-9]{12}$/');
});

it('ne laisse ni retirer ni déplacer une étape d\'un parcours possédé, mais laisse corriger et ajouter', function () {
    $trail = trReady();
    trOwned($trail);
    [$first, $second] = $trail->steps()->get()->all();
    $admin = app(TrailAdmin::class);

    expect(fn () => $admin->saveSteps($trail, [trStep('Départ', ['id' => $first->id])]))->toThrow(DomainException::class)
        ->and(fn () => $admin->saveSteps($trail, [trStep('Arrivée', ['id' => $second->id]), trStep('Départ', ['id' => $first->id])]))->toThrow(DomainException::class)
        ->and(fn () => $admin->saveSteps($trail, [trStep('Avant'), trStep('Départ', ['id' => $first->id]), trStep('Arrivée', ['id' => $second->id])]))->toThrow(DomainException::class);
    expect($trail->steps()->pluck('id')->all())->toBe([$first->id, $second->id]);

    $admin->saveSteps($trail, [trStep('Départ corrigé', ['id' => $first->id]), trStep('Arrivée', ['id' => $second->id]), trStep('Bonus')]);

    expect($trail->steps()->with('fr')->get()->pluck('fr.title')->all())->toBe(['Départ corrigé', 'Arrivée', 'Bonus']);
});

it('n\'écrit au journal ni code ni réponse en clair', function () {
    $this->actingAs(trMember(), 'admin');
    $trail = trReady();
    $codes = $trail->steps()->pluck('qr_code');

    $logs = AuditLog::where('subject_type', 'trail_step')->get();

    expect($logs)->not->toBeEmpty()
        ->and($logs->pluck('actor_type')->unique()->all())->toBe(['admin_user'])
        ->and($logs->toJson())->not->toContain($codes[0])->not->toContain($codes[1])->not->toContain('réponse');
});

// --- Publication ---

it('publie un parcours complet, puis le dépublie, et le trace', function () {
    $trail = trReady();
    $page = trPage();

    $page->callAction(TestAction::make('publish')->table($trail))->assertNotified('Parcours publié');
    expect($trail->refresh()->status)->toBe(Trail::PUBLISHED);

    $page->callAction(TestAction::make('unpublish')->table($trail))->assertNotified('Parcours dépublié');
    expect($trail->refresh()->status)->toBe(Trail::DRAFT)
        ->and(AuditLog::where('subject_type', 'trail')->where('action', 'trail.updated')->orderBy('id')->get()->pluck('after.status')->all())->toBe(['published', 'draft']);
});

it('refuse de publier ce qui ne peut pas se vendre ou se jouer', function (Closure $make, string $message) {
    $trail = $make();

    trPage()->callAction(TestAction::make('publish')->table($trail))->assertNotified($message);

    expect($trail->refresh()->status)->toBe(Trail::DRAFT);
})->with([
    'sans étape' => [fn () => Trail::factory()->create(), 'Un parcours ne se publie pas sans étape.'],
    'guidé' => [fn () => trReady(['type' => 'guided']), 'Ce type de parcours ne se vend pas encore par le jeu : il reste en brouillon.'],
    'groupe' => [fn () => trReady(['type' => 'group']), 'Ce type de parcours ne se vend pas encore par le jeu : il reste en brouillon.'],
    'sans prix' => [fn () => trReady(['price_xof' => 0]), 'Un parcours ne se publie pas sans prix en FCFA.'],
    'à distance, étape sans réponse' => [function () {
        $trail = Trail::factory()->create(['type' => 'remote']);
        app(TrailAdmin::class)->saveSteps($trail, [trStep('Départ'), trStep('Arrivée', ['answer' => null])]);

        return $trail;
    }, "L'étape 2 n'a pas de titre, ou pas de code ou de réponse : le joueur y resterait bloqué."],
]);

it('montre « Publier » au brouillon et « Dépublier » au publié', function () {
    $draft = Trail::factory()->create();
    $published = Trail::factory()->published()->create();

    trPage()
        ->assertActionVisible(TestAction::make('publish')->table($draft))
        ->assertActionHidden(TestAction::make('unpublish')->table($draft))
        ->assertActionHidden(TestAction::make('publish')->table($published))
        ->assertActionVisible(TestAction::make('unpublish')->table($published));
});

it('refuse une publication demandée deux fois', function () {
    $trail = trReady();
    app(TrailAdmin::class)->publish($trail);

    expect(fn () => app(TrailAdmin::class)->publish($trail))->toThrow(DomainException::class);
});

// --- Autour ---

it('laisse un parcours dépublié à celui qui le possède, et le retire aux autres', function () {
    $this->seed();
    trailsOn();
    $trail = soldTrail();
    $owner = trailPlayer();
    settleTrail(buyTrail($owner, $trail)->json('data.payment.id'));

    app(TrailAdmin::class)->unpublish($trail);

    readTrails($owner)->assertJsonCount(1, 'data')->assertJsonPath('data.0.purchase.status', 'active');
    readTrails($owner, "/{$trail->id}")->assertOk()->assertJsonPath('data.steps.0.status', 'current');
    $other = trailPlayer();
    readTrails($other)->assertJsonCount(0, 'data');
    readTrails($other, "/{$trail->id}")->assertStatus(404);
    buyTrail($other, $trail)->assertStatus(404);
});

it('nomme le parcours dans le module Paiements et signale un paiement encaissé sans livraison', function () {
    $trail = Trail::factory()->create();
    $delivered = Payment::factory()->create(['product' => "trail:{$trail->id}"]);
    $delivered->forceFill(['status' => Payment::SUCCEEDED, 'delivered_at' => now()])->save();
    Payment::factory()->create(['product' => "trail:{$trail->id}"])->forceFill(['status' => Payment::SUCCEEDED])->save();

    $response = $this->actingAs(trMember(), 'admin')->get('/admin/payments');

    $response->assertSee('Parcours « Parcours de test »')->assertSee('Encaissé, rien de livré : à rembourser');
    expect(substr_count($response->getContent(), 'Encaissé, rien de livré'))->toBe(1);
});

// --- Groupe H : corrections de la relecture ---

it('refuse une modification qui rendrait un parcours publié invendable ou injouable', function () {
    $trail = trReady(['type' => 'remote']);
    $admin = app(TrailAdmin::class);
    $admin->publish($trail);
    [$first, $second] = $trail->steps()->get()->all();
    $kept = [trStep('Départ', ['id' => $first->id]), trStep('Arrivée', ['id' => $second->id])];

    // Type qui ne se vend pas, prix nul, plus aucune étape, étape ajoutée sans réponse : tout est défait.
    expect(fn () => $admin->save($trail->fresh(), trData(['type' => 'guided'])))->toThrow(DomainException::class)
        ->and(fn () => $admin->save($trail->fresh(), trData(['type' => 'remote', 'price_xof' => 0])))->toThrow(DomainException::class)
        ->and(fn () => $admin->saveSteps($trail->fresh(), []))->toThrow(DomainException::class)
        ->and(fn () => $admin->saveSteps($trail->fresh(), [...$kept, trStep('Sans réponse', ['answer' => null])]))->toThrow(DomainException::class);

    expect($trail->fresh())->type->toBe('remote')->price_xof->toBe(2000)->status->toBe(Trail::PUBLISHED)
        ->and($trail->steps()->count())->toBe(2);

    // Une modification saine passe toujours.
    $admin->save($trail->fresh(), trData(['type' => 'remote', 'price_xof' => 2500]));
    $admin->saveSteps($trail->fresh(), [...$kept, trStep('Bonus')]);
    expect($trail->fresh()->price_xof)->toBe(2500)->and($trail->steps()->count())->toBe(3);
});

it('dit pourquoi la fiche d\'un parcours publié n\'est pas enregistrée', function () {
    $trail = trReady();
    app(TrailAdmin::class)->publish($trail);

    trPage()->callAction(TestAction::make('edit')->table($trail), ['type' => 'guided'])
        ->assertNotified('Ce type de parcours ne se vend pas encore par le jeu : il reste en brouillon.');

    expect($trail->fresh()->type)->toBe('self_guided');
});

it('ne reporte pas sur un nouveau créateur la part due à l\'ancien', function () {
    $former = Creator::factory()->create();
    $trail = Trail::factory()->published()->create(['creator_id' => $former->id, 'creator_share_percent' => 30]);
    trOwned($trail, ['creator_id' => $former->id, 'creator_amount' => 600]);
    $this->actingAs(trMember(), 'admin')->get('/admin/trails')->assertSee('600 FCFA');

    $trail->update(['creator_id' => Creator::factory()->create(['name' => 'Nouveau créateur'])->id]);

    $this->get('/admin/trails')->assertSee('Nouveau créateur')->assertDontSee('600 FCFA');
});

// --- Restes du lot 6 : fiche du créateur, QR codes à imprimer ---

it('laisse relire la fiche du créateur, coordonnées de reversement comprises', function (AdminRole $role) {
    $creator = Creator::factory()->create(['name' => 'Guide exemple', 'payout_contact' => 'MoMo 97000000']);
    $trail = Trail::factory()->create(['creator_id' => $creator->id]);

    trPage($role)->mountAction(TestAction::make('creator')->table($trail))
        ->assertActionDataSet(['name' => 'Guide exemple', 'type' => 'guide', 'payout_contact' => 'MoMo 97000000']);
})->with([AdminRole::Sales, AdminRole::Admin]);

it('ne montre ni la fiche du créateur ni les QR codes à un rôle sans accès aux parcours', function (AdminRole $role) {
    Trail::factory()->create(['creator_id' => Creator::factory()->create(['payout_contact' => 'MoMo 97000000'])->id]);

    trPage($role)->assertForbidden()->assertDontSee('97000000');
})->with([AdminRole::Validator, AdminRole::Support]);

it('n\'offre pas « Créateur » sur un parcours sans créateur', function () {
    trPage()->assertActionHidden(TestAction::make('creator')->table(Trail::factory()->create()));
});

it('corrige les coordonnées de reversement, le trace sans leur valeur, et ne les rend dans aucune réponse', function () {
    $this->seed();
    trailsOn();
    $creator = Creator::factory()->create(['name' => 'Guide exemple', 'payout_contact' => 'MoMo 97000000']);
    $trail = soldTrail(['creator_id' => $creator->id]);
    $member = trMember();
    $this->actingAs($member, 'admin');

    Livewire::test(ManageTrails::class)
        ->callAction(TestAction::make('creator')->table($trail), ['payout_contact' => 'Flooz 96111111'])
        ->assertHasNoActionErrors()
        ->assertNotified('Créateur enregistré');

    $log = AuditLog::where('action', 'creator.updated')->sole();
    expect($creator->refresh()->payout_contact)->toBe('Flooz 96111111')
        ->and($log->actor_id)->toBe((string) $member->id)
        ->and($log->before)->toBe(['payout_contact' => '***'])
        ->and($log->after)->toBe(['name' => 'Guide exemple', 'payout_contact' => '***'])
        ->and(AuditLog::all()->toJson())->not->toContain('97000000')->not->toContain('96111111');

    // Ni la liste, ni le détail, ni l'achat ne les rendent, ni la page de l'administration hors de la fenêtre.
    $player = trailPlayer();
    $answers = readTrails($player)->assertOk()->getContent()
        .buyTrail($player, $trail)->assertSuccessful()->getContent()
        .readTrails($player, "/{$trail->id}")->getContent()
        .$this->actingAs($member, 'admin')->get('/admin/trails')->assertOk()->getContent();
    expect($answers)->not->toContain('96111111')->not->toContain('payout');
});

it('montre le QR à imprimer de chaque étape à code, avec l\'adresse que lit la PWA, sans rien écrire au journal', function () {
    config(['duel.frontend_url' => 'https://jeu.example/']);
    $trail = trReady();
    [$first, $second] = $trail->steps()->get()->all();
    $second->update(['qr_code' => null]); // étape sans code : pas d'image
    $page = trPage();
    $logs = AuditLog::count();

    $shown = (string) $page->instance()->getTable()->getAction('qr')->record($trail)->getModalContent();

    expect(app(TrailAdmin::class)->stepUrl($first))->toBe("https://jeu.example/#/parcours/{$trail->id}?code={$first->qr_code}")
        ->and(app(TrailAdmin::class)->stepUrl($second))->toBeNull()
        ->and($shown)->toContain('data:image/svg+xml;base64,', '1. Départ', $first->qr_code, "https://jeu.example/#/parcours/{$trail->id}?code={$first->qr_code}")
        ->not->toContain('Arrivée')
        ->and(substr_count($shown, '<img'))->toBe(1)
        ->and(AuditLog::count())->toBe($logs);

    $first->update(['qr_code' => null]);
    expect((string) $page->instance()->getTable()->getAction('qr')->record($trail)->getModalContent())
        ->toContain('Aucune étape de ce parcours')->not->toContain('<img');
});

it('n\'offre « QR codes » que sur un parcours sur place', function () {
    trPage()
        ->assertActionVisible(TestAction::make('qr')->table(Trail::factory()->create()))
        ->assertActionHidden(TestAction::make('qr')->table(Trail::factory()->create(['type' => 'remote'])));
});
