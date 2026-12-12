<?php

use App\Enums\AdminRole;
use App\Enums\AdminStatus;
use App\Filament\Resources\AdminUsers\Pages\ManageAdminUsers;
use App\Filament\Resources\Questions\Pages\ManageQuestions;
use App\Filament\Resources\Rewards\Pages\ManageRewards;
use App\Filament\Resources\Seasons\Pages\ManageSeasons;
use App\Models\AdminUser;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\Duel;
use App\Models\NotificationCampaign;
use App\Models\Player;
use App\Models\Question;
use App\Models\QuestionReport;
use App\Models\Reward;
use App\Models\Season;
use App\Models\Sponsor;
use App\Models\Tournament;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\AntiCheat;
use App\Services\Dashboard;
use App\Services\Notifications;
use App\Services\QuestionImporter;
use App\Services\QuestionWorkflow;
use App\Services\Settings;
use App\Services\SponsorExposure;
use App\Services\Tournaments;
use App\Services\Webhooks;
use Database\Factories\QuestionFactory;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

// Revue fonctionnelle du 12 décembre 2026 : un test par correction (docs/revue-fonctionnelle.md, § 5).

beforeEach(function () {
    $this->seed();
    $this->travelTo('2027-01-09 16:00:00');
});

function fxMember(AdminRole $role = AdminRole::Admin): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

/** La saison Vodun du jeu de départ, passée active. */
function fxSeason(): Season
{
    $season = Season::where('name', 'Vodun')->sole();
    $season->forceFill(['status' => 'active'])->save();

    return $season->refresh();
}

function fxFeatures(bool $tournaments, bool $endowed): void
{
    app(Settings::class)->set('features', ['trails' => false, 'purchases' => false, 'tournaments' => $tournaments, 'endowed_tournaments' => $endowed, 'whatsapp_bot' => false]);
}

/** Tournoi programmé à 17 h dans la saison active, doté d'un lot. */
function fxEndowedTournament(): Tournament
{
    $tournament = Tournament::create([
        'name' => 'Tournoi du samedi', 'season_id' => fxSeason()->id, 'country' => config('duel.country'),
        'starts_at' => '2027-01-09 17:00:00', 'ends_at' => '2027-01-09 17:30:00',
    ])->refresh();
    Reward::create(['label' => 'Un week-end à Ouidah', 'season_id' => $tournament->season_id, 'condition' => '1er', 'tournament_id' => $tournament->id]);

    return $tournament;
}

function fxSponsor(string $status): Sponsor
{
    return Sponsor::create([
        'name' => 'Sponsor exemple', 'tier' => 'gold', 'amount' => 750000, 'status' => $status,
        'contact' => 'direction@sponsor.example', 'logo_path' => 'sponsors/logo.png',
    ])->refresh();
}

function fxPushCampaign(string $status, string $at): NotificationCampaign
{
    config(['push.vapid' => ['subject' => null, 'public_key' => null, 'private_key' => null]]);
    $campaign = NotificationCampaign::create([
        'title' => 'La saison commence', 'message' => 'Défie tes amis.', 'locale' => 'fr', 'country' => 'BJ',
        'target' => 'all', 'channel' => 'push', 'scheduled_at' => $at,
    ]);
    $campaign->forceFill(['status' => $status])->saveQuietly();

    return $campaign->refresh();
}

/** Saisie valide du formulaire de question, avec une période de validité. */
function fxQuestionForm(string $from, string $until): array
{
    return [
        'fr' => ['prompt' => 'Quelle est la capitale officielle du Bénin ?', 'answers' => ['Cotonou', 'Porto-Novo', 'Abomey', 'Parakou'], 'explanation' => null],
        'en' => ['prompt' => null, 'answers' => [null, null, null, null], 'explanation' => null],
        'correct_number' => 2, 'theme' => 'geography', 'event' => null, 'difficulty' => 1, 'source' => 'Constitution du Bénin',
        'valid_from' => $from, 'valid_until' => $until,
    ];
}

// --- Saisons : une saison finie et jamais close ---

it('alerte l\'équipe une fois par jour quand une saison finie reste active, et la met dans « À traiter »', function () {
    fxSeason();
    $this->travelTo('2027-01-20 09:00:00');
    Log::spy();

    $this->artisan('seasons:activate-due')->assertSuccessful();
    $this->artisan('seasons:activate-due')->assertSuccessful();

    Log::shouldHaveReceived('error')->withArgs(fn (string $message): bool => str_contains($message, 'toujours active'))->once();
    expect(app(Dashboard::class)->todo(AdminRole::Admin)['seasons'])->toBe(1);
});

it('ne dit rien d\'une saison active dans ses dates', function () {
    fxSeason();
    Log::spy();

    $this->artisan('seasons:activate-due')->assertSuccessful();

    Log::shouldNotHaveReceived('error');
    expect(app(Dashboard::class)->todo(AdminRole::Admin)['seasons'])->toBe(0);
});

// --- Tournois dotés : fermés tant que l'avis juridique n'est pas reçu ---

it('refuse d\'ouvrir un tournoi doté et cache son lot tant que l\'interrupteur est coupé', function () {
    fxFeatures(tournaments: true, endowed: false);
    $tournament = fxEndowedTournament();

    expect(fn () => app(Tournaments::class)->open($tournament))
        ->toThrow(DomainException::class, __('admin.tournaments.endowed_refused'))
        ->and($tournament->refresh()->status)->toBe('scheduled')
        ->and(app(Tournaments::class)->catalogue(Player::factory()->create())[0]['prize'])->toBeNull();
});

it('ouvre un tournoi doté et montre son lot une fois l\'interrupteur levé', function () {
    QuestionFactory::playableBank();
    fxFeatures(tournaments: true, endowed: true);
    $tournament = fxEndowedTournament();

    app(Tournaments::class)->open($tournament);

    expect($tournament->refresh()->status)->toBe('live')
        ->and(app(Tournaments::class)->catalogue(Player::factory()->create())[0]['prize'])->toBe('Un week-end à Ouidah');
});

it('dit à l\'équipe qu\'un tournoi n\'a pas pu s\'ouvrir, et le met dans « À traiter »', function () {
    fxFeatures(tournaments: true, endowed: false);
    fxEndowedTournament();
    $this->travelTo('2027-01-09 17:10:00');
    Log::spy();

    app(Tournaments::class)->tick();

    Log::shouldHaveReceived('error')->withArgs(fn (string $message): bool => str_starts_with($message, 'Tournoi '))->once();
    expect(app(Dashboard::class)->todo(AdminRole::Sales)['tournaments'])->toBe(1);
});

it('ne propose de lier un lot à un tournoi qu\'avec l\'interrupteur levé', function () {
    $this->actingAs(fxMember(AdminRole::Sales), 'admin');

    Livewire::test(ManageRewards::class)->mountAction('create')->assertFormFieldHidden('tournament_id');

    fxFeatures(tournaments: true, endowed: true);
    Livewire::test(ManageRewards::class)->mountAction('create')->assertFormFieldVisible('tournament_id');
});

// --- Questions : signalements, période de validité, soumission groupée, import ---

it('referme les signalements d\'une question republiée ou retirée, et l\'écrit au journal', function (string $from, string $decision) {
    $member = fxMember(AdminRole::Validator);
    $this->actingAs($member, 'admin');
    $question = Question::factory()->translated('fr')->create(['status' => $from, 'source' => 'Musée de Ouidah']);
    $report = QuestionReport::create(['question_id' => $question->id, 'player_id' => Player::factory()->create()->id, 'reason' => 'Réponse fausse', 'status' => 'open']);

    $decision === 'republished'
        ? app(QuestionWorkflow::class)->publish($question, $member)
        : app(QuestionWorkflow::class)->retire($question);

    expect($report->refresh())->status->toBe('handled')->handled_by->toBe($member->id)->handled_at->not->toBeNull()
        ->and(AuditLog::where('action', 'question_report.handled')->sole()->after)->toMatchArray(['reports' => 1, 'decision' => $decision]);
})->with([
    'republiée' => ['pending', 'republished'],
    'retirée' => ['published', 'retired'],
]);

it('enregistre la période de validité saisie dans le formulaire', function () {
    $this->actingAs(fxMember(AdminRole::Validator), 'admin');

    Livewire::test(ManageQuestions::class)->callAction('create', fxQuestionForm('2027-01-10', '2027-01-31'))->assertHasNoActionErrors();

    expect(Question::sole())->valid_from->toDateString()->toBe('2027-01-10')->valid_until->toDateString()->toBe('2027-01-31');
});

it('refuse une période de validité qui finit avant de commencer', function () {
    $this->actingAs(fxMember(AdminRole::Validator), 'admin');

    Livewire::test(ManageQuestions::class)->callAction('create', fxQuestionForm('2027-01-31', '2027-01-10'))->assertHasActionErrors(['valid_until']);

    expect(Question::count())->toBe(0);
});

it('soumet la sélection d\'un coup et laisse de côté ce qui ne peut pas l\'être', function () {
    $this->actingAs(fxMember(AdminRole::Validator), 'admin');
    $ready = Question::factory()->translated('fr')->count(2)->create(['status' => 'draft', 'source' => 'Musée de Ouidah']);
    $unsourced = Question::factory()->translated('fr')->create(['status' => 'draft', 'source' => null]);

    Livewire::test(ManageQuestions::class)
        ->selectTableRecords([...$ready->modelKeys(), $unsourced->id])
        ->callAction(TestAction::make('submit_selected')->table()->bulk())
        ->assertNotified();

    expect($ready->map->refresh()->pluck('status')->all())->toBe(['pending', 'pending'])
        ->and($unsourced->refresh()->status)->toBe('draft');
});

it('refuse à l\'import un code d\'événement inconnu', function () {
    $entry = [
        'ref' => 'VD-001', 'bonne_reponse' => 2, 'theme' => 'history', 'difficulte' => 1, 'source' => 'Musée de Ouidah',
        'fr' => ['enonce' => 'Quelle ville accueille les Vodun Days ?', 'reponses' => ['Cotonou', 'Ouidah', 'Abomey', 'Parakou']],
    ];
    $check = fn (string $event): array => app(QuestionImporter::class)->check($entry + ['evenement' => $event], ['history'], true);

    expect($check('vodun_days'))->toBe([])
        ->and($check('vodoun_days'))->toHaveCount(1);
});

// --- Sponsors : un prospect n'est pas servi ---

it('ne sert pas le logo d\'un sponsor encore prospect', function () {
    $season = fxSeason();
    $prospect = fxSponsor('prospect');
    $season->forceFill(['sponsor_id' => $prospect->id])->save();
    $player = Player::factory()->create();

    expect(app(SponsorExposure::class)->serve($player, 'home'))->toBeNull()
        ->and(DB::table('sponsor_exposures')->count())->toBe(0);

    $prospect->update(['status' => 'signed']);
    expect(app(SponsorExposure::class)->serve($player, 'home'))->toMatchArray(['name' => 'Sponsor exemple']);
});

it('ne lie pas un prospect à une saison', function () {
    $this->actingAs(fxMember(AdminRole::Sales), 'admin');
    $prospect = fxSponsor('prospect');

    Livewire::test(ManageSeasons::class)
        ->callAction('create', ['name' => 'Royaumes', 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-28', 'event' => 'gaani', 'sponsor_id' => $prospect->id])
        ->assertHasActionErrors(['sponsor_id']);
});

// --- Lots : contacter le gagnant ---

it('montre au commercial le numéro vérifié du gagnant, et l\'écrit au journal', function () {
    $this->actingAs(fxMember(AdminRole::Sales), 'admin');
    $winner = Player::factory()->create(['nickname' => 'Koffi_229', 'phone' => '+2290197000001', 'phone_verified_at' => now()]);
    $reward = Reward::create(['label' => 'Nuit d\'hôtel à Ouidah', 'season_id' => fxSeason()->id, 'condition' => '1er', 'winner_id' => $winner->id, 'status' => 'assigned']);

    Livewire::test(ManageRewards::class)
        ->mountAction(TestAction::make('contact')->table($reward))
        ->assertMountedActionModalSee('Koffi_229 · +2290197000001');

    expect(AuditLog::where('action', 'reward.contact_viewed')->sole())
        ->subject_id->toBe((string) $reward->id)
        ->after->toBe(['label' => 'Nuit d\'hôtel à Ouidah', 'winner_id' => $winner->id]);
});

it('ne montre pas un numéro que le gagnant n\'a pas vérifié', function () {
    $this->actingAs(fxMember(AdminRole::Sales), 'admin');
    $winner = Player::factory()->create(['nickname' => 'Koffi_229', 'phone' => '+2290197000002', 'phone_verified_at' => null]);
    $reward = Reward::create(['label' => 'Nuit d\'hôtel à Ouidah', 'season_id' => fxSeason()->id, 'condition' => '1er', 'winner_id' => $winner->id, 'status' => 'assigned']);

    Livewire::test(ManageRewards::class)
        ->mountAction(TestAction::make('contact')->table($reward))
        ->assertMountedActionModalSee('Koffi_229 · aucun numéro vérifié')
        ->assertMountedActionModalDontSee('+2290197000002');
});

// --- Webhooks : l'attribution d'un lot ne part qu'à son sponsor ---

it('n\'envoie l\'attribution d\'un lot qu\'à l\'équipe et au sponsor du lot', function () {
    Queue::fake(); // les envois restent en attente : rien ne part sur le réseau
    $mine = fxSponsor('signed');
    $other = fxSponsor('signed');
    $team = Webhook::factory()->create(['events' => ['reward.assigned']]);
    $sponsorHook = Webhook::factory()->create(['events' => ['reward.assigned'], 'api_key_id' => ApiKey::factory()->create(['sponsor_id' => $mine->id])->id]);
    Webhook::factory()->create(['events' => ['reward.assigned'], 'api_key_id' => ApiKey::factory()->create(['sponsor_id' => $other->id])->id]);

    app(Webhooks::class)->dispatch('reward.assigned', ['id' => 1], $mine->id);

    expect(WebhookDelivery::orderBy('webhook_id')->pluck('webhook_id')->all())->toBe([$team->id, $sponsorHook->id]);
});

// --- Tableau de bord ---

it('ne compte rien à traduire tant que l\'anglais n\'est pas ouvert aux joueurs', function () {
    Question::factory()->translated('fr')->create(['status' => 'published']);
    $settings = app(Settings::class);

    $settings->set('locales', ['fr']);
    expect(app(Dashboard::class)->todo(AdminRole::Admin)['translations'])->toBe(0);

    $settings->set('locales', ['fr', 'en']);
    expect(app(Dashboard::class)->todo(AdminRole::Admin)['translations'])->toBe(1);
});

// --- Notifications : une campagne push sans clés VAPID ---

it('refuse de programmer une campagne push sans clés VAPID', function () {
    $campaign = fxPushCampaign('draft', '2027-01-10 08:00:00');

    expect(fn () => app(Notifications::class)->schedule($campaign))->toThrow(DomainException::class, __('admin.notifications.refusals.push_not_configured'))
        ->and($campaign->refresh()->status)->toBe('draft');
});

it('dit à l\'équipe qu\'une campagne programmée n\'est pas partie', function () {
    $campaign = fxPushCampaign('scheduled', '2027-01-09 15:00:00');
    Log::spy();

    app(Notifications::class)->dispatchDue();

    Log::shouldHaveReceived('error')->withArgs(fn (string $message): bool => str_starts_with($message, 'Campagne '))->once();
    expect($campaign->refresh()->status)->toBe('scheduled');
});

// --- Équipe : réinitialiser l'accès d'un membre ---

it('réinitialise l\'accès d\'un membre : mot de passe provisoire, second facteur à refaire, journal', function () {
    $this->actingAs(fxMember(), 'admin');
    $member = AdminUser::factory()->role(AdminRole::Validator)->withTwoFactor()->create(['password' => 'ancien-mot-de-passe', 'password_changed_at' => now()]);

    Livewire::test(ManageAdminUsers::class)
        ->callAction(TestAction::make('reset_access')->table($member))
        ->assertNotified();

    $member->refresh();
    expect(Hash::check('ancien-mot-de-passe', $member->password))->toBeFalse()
        ->and($member->password_changed_at)->toBeNull()
        ->and($member->app_authentication_secret)->toBeNull()
        ->and(AuditLog::where('action', 'admin_user.access_reset')->sole()->subject_id)->toBe((string) $member->id);
});

it('ne laisse réinitialiser l\'accès qu\'à un administrateur, et jamais le sien', function () {
    $admin = fxMember();
    $member = AdminUser::factory()->role(AdminRole::Validator)->withTwoFactor()->create();
    $suspended = AdminUser::factory()->role(AdminRole::Validator)->status(AdminStatus::Suspended)->create();

    $this->actingAs($admin, 'admin');
    Livewire::test(ManageAdminUsers::class)
        ->assertActionVisible(TestAction::make('reset_access')->table($member))
        ->assertActionHidden(TestAction::make('reset_access')->table($admin))
        ->assertActionHidden(TestAction::make('reset_access')->table($suspended));

    expect($member->can('resetAccess', $admin))->toBeFalse();
});

// --- Maintenance : les webhooks entrants passent ---

it('reçoit les webhooks de paiement et de SMS pendant la maintenance', function () {
    app(Settings::class)->set('maintenance', true);

    expect($this->postJson('/api/v1/webhooks/payments/fedapay', [])->status())->not->toBe(503)
        ->and($this->postJson('/api/v1/webhooks/sms/textbee', [])->status())->not->toBe(503);
    $this->getJson('/api/v1/health')->assertOk();
    $this->postJson('/api/v1/players', ['nickname' => 'Koffi_229', 'city' => 'Ouidah'])->assertStatus(503);
});

// --- Anti-triche : l'annulation débite la ville créditée ---

it('débite à l\'annulation la ville créditée par le duel, même si le joueur a déménagé', function () {
    $season = fxSeason();
    DB::table('city_scores')->insert([
        ['season_id' => $season->id, 'city' => 'Ouidah', 'country' => 'BJ', 'kind' => 'home', 'points' => 200],
        ['season_id' => $season->id, 'city' => 'Paris', 'country' => 'FR', 'kind' => 'diaspora', 'points' => 100],
    ]);
    $duel = Duel::factory()->create([
        'state' => 'finished', 'finished_at' => now(), 'season_id' => $season->id,
        'player_a_id' => Player::factory()->create(['city' => 'Paris'])->id, 'city_points_a' => 80, 'city_a' => 'Ouidah',
    ]);
    $this->actingAs(fxMember(AdminRole::Support), 'admin');

    app(AntiCheat::class)->cancel($duel);

    expect(DB::table('city_scores')->where('season_id', $season->id)->orderBy('city')->pluck('points', 'city')->all())
        ->toBe(['Ouidah' => 120, 'Paris' => 100]);
});
