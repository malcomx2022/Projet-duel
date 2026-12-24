<?php

use App\Enums\AdminRole;
use App\Filament\Widgets\ActivityStats;
use App\Filament\Widgets\DuelsPerDayChart;
use App\Filament\Widgets\RevenueStats;
use App\Filament\Widgets\TodoStats;
use App\Models\AdminUser;
use App\Models\ApiKey;
use App\Models\CheatFlag;
use App\Models\Duel;
use App\Models\DuelAnswer;
use App\Models\Payment;
use App\Models\Player;
use App\Models\Question;
use App\Models\QuestionReport;
use App\Models\Reward;
use App\Models\Season;
use App\Models\Sponsor;
use App\Models\Webhook;
use App\Services\Dashboard;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

// Lot 3, groupe J : tableau de bord de l'administration (docs/plans/lot-3.md).
// « Maintenant » est fixé au dimanche 10 janvier 2027 à midi UTC, soit 13 h à Cotonou : hier est le 9 janvier.

beforeEach(fn () => $this->travelTo(Carbon::parse('2027-01-10 12:00:00', 'UTC')));

function dbMember(AdminRole $role = AdminRole::Admin): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

// Un joueur a reçu une question à cette heure (UTC) : c'est ce qui le compte comme actif.
function dbPlayed(Player $player, string $at): void
{
    DuelAnswer::create([
        'duel_id' => Duel::factory()->create(['player_a_id' => $player->id])->id, 'player_id' => $player->id,
        'position' => 1, 'elapsed_ms' => 1000, 'served_at' => Carbon::parse($at, 'UTC'),
    ]);
}

function dbFinished(string $at, array $attributes = []): Duel
{
    return Duel::factory()->create($attributes + ['state' => 'finished', 'finished_at' => Carbon::parse($at, 'UTC')]);
}

// --- Accès ---

it('ouvre le tableau de bord aux quatre rôles, rangé dans Pilotage', function (AdminRole $role) {
    $this->actingAs(dbMember($role), 'admin')
        ->get('/admin')
        ->assertOk()
        ->assertSeeInOrder(['Pilotage', 'Tableau de bord']);
})->with(AdminRole::cases());

// --- J1 : chiffres d'activité ---

it('rend des zéros et aucun taux sur une base vide', function () {
    $activity = app(Dashboard::class)->activity();

    expect($activity['active_players'])->toBe(0)
        ->and($activity['duels_yesterday'])->toBe(0)
        ->and($activity['retention'])->toBeNull()
        ->and($activity['challenges'])->toBe(0)
        ->and($activity['days'])->toHaveCount(14)
        ->and(array_sum(array_column($activity['days'], 'duels')))->toBe(0);

    $this->actingAs(dbMember(), 'admin');
    Livewire::test(ActivityStats::class)
        ->assertSee(['Joueurs actifs sur 7 jours', 'Duels hier', 'Retour à J+7', 'Défis par lien relevés sur 7 jours', '—']);
});

it('compte les joueurs actifs sur sept jours, une fois chacun', function () {
    [$regular, $occasional, $gone] = Player::factory()->count(3)->create();
    dbPlayed($regular, '2027-01-09 10:00');
    dbPlayed($regular, '2027-01-08 10:00');
    dbPlayed($occasional, '2027-01-04 10:00'); // il y a six jours
    dbPlayed($gone, '2027-01-02 10:00');       // il y a huit jours

    expect(app(Dashboard::class)->activity()['active_players'])->toBe(2);
});

it('compte les duels d\'hier et les quatorze derniers jours, à l\'heure de Cotonou', function () {
    dbFinished('2027-01-08 23:30');                     // 9 janvier, 0 h 30 à Cotonou : hier
    dbFinished('2027-01-09 15:00');                     // hier
    dbFinished('2027-01-09 23:30');                     // 10 janvier à Cotonou : aujourd'hui, pas encore compté
    dbFinished('2027-01-09 12:00', ['mode' => 'daily', 'player_b_id' => null]); // le défi du jour n'est pas un duel
    Duel::factory()->create();                          // en cours
    dbFinished('2027-01-03 10:00');
    dbFinished('2026-12-26 23:30');                     // 27 décembre à Cotonou : premier jour de la fenêtre
    dbFinished('2026-12-26 10:00');                     // 26 décembre : hors de la fenêtre

    $activity = app(Dashboard::class)->activity();
    $days = array_column($activity['days'], 'duels', 'day');

    expect($activity['duels_yesterday'])->toBe(2)
        ->and(array_keys($days))->toHaveCount(14)
        ->and(array_key_first($days))->toBe('2026-12-27')
        ->and(array_key_last($days))->toBe('2027-01-09')
        ->and(array_filter($days))->toBe(['2026-12-27' => 1, '2027-01-03' => 1, '2027-01-09' => 2]);
});

it('calcule le retour à J+7 sur les inscrits d\'il y a sept jours', function () {
    // Inscrits le 2 janvier (heure de Cotonou) : quatre joueurs, dont un seul a joué hier.
    $cohort = Player::factory()->count(4)->create(['created_at' => Carbon::parse('2027-01-02 10:00', 'UTC')]);
    dbPlayed($cohort[0], '2027-01-09 10:00');
    dbPlayed($cohort[1], '2027-01-05 10:00');           // revenu, mais pas hier
    // Hors de la cohorte, même s'ils ont joué hier : inscrit la veille, et compte de l'équipe.
    dbPlayed(Player::factory()->create(['created_at' => Carbon::parse('2027-01-01 22:00', 'UTC')]), '2027-01-09 10:00');
    dbPlayed(Player::factory()->create(['created_at' => Carbon::parse('2027-01-02 10:00', 'UTC'), 'is_staff' => true]), '2027-01-09 10:00');

    expect(app(Dashboard::class)->activity()['retention'])->toBe(25);

    $this->actingAs(dbMember(), 'admin');
    Livewire::test(ActivityStats::class)->assertSee('25 %');
});

it('compte les défis par lien relevés sur sept jours', function () {
    Duel::factory()->create(['mode' => 'challenge', 'created_at' => Carbon::parse('2027-01-08 10:00', 'UTC')]);
    Duel::factory()->create(['mode' => 'challenge', 'created_at' => Carbon::parse('2027-01-01 10:00', 'UTC')]);
    Duel::factory()->create(['created_at' => Carbon::parse('2027-01-08 10:00', 'UTC')]); // duel direct

    expect(app(Dashboard::class)->activity()['challenges'])->toBe(1);
});

it('garde les chiffres d\'activité cinq minutes en cache', function () {
    $dashboard = app(Dashboard::class);
    expect($dashboard->activity()['duels_yesterday'])->toBe(0);

    dbFinished('2027-01-09 15:00');
    expect($dashboard->activity()['duels_yesterday'])->toBe(0);

    $this->travel(301)->seconds();
    expect($dashboard->activity()['duels_yesterday'])->toBe(1);
});

it('prépare le graphique des duels par jour', function () {
    dbFinished('2027-01-09 15:00');
    $this->actingAs(dbMember(AdminRole::Support), 'admin');

    Livewire::test(DuelsPerDayChart::class)->assertOk()->assertSee(['Duels par jour', '14 derniers jours · maximum 1']);
});

// --- J2 : « À traiter » par rôle ---

it('ne montre à chaque rôle que les compteurs de ses modules', function (AdminRole $role, array $expected) {
    $season = Season::forceCreate(['name' => 'Vodun', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17', 'status' => 'active']);
    Question::factory()->create(['status' => 'pending']);
    Question::factory()->count(2)->create(['status' => 'published']);
    // Deux questions signalées, trois signalements ouverts en tout ; un signalement déjà traité ne compte pas.
    [$first, $second, $third] = Question::factory()->count(3)->create(['status' => 'published']);
    foreach ([[$first, 'open'], [$first, 'open'], [$second, 'open'], [$third, 'handled']] as [$question, $status]) {
        QuestionReport::create(['question_id' => $question->id, 'player_id' => Player::factory()->create()->id, 'reason' => 'Motif de test', 'status' => $status]);
    }
    CheatFlag::create(['duel_id' => dbFinished('2027-01-09 15:00')->id, 'rule' => 'loop', 'detail' => ['count' => 6]]);
    CheatFlag::create(['duel_id' => dbFinished('2027-01-09 16:00')->id, 'rule' => 'loop', 'detail' => ['count' => 7], 'decision' => 'cleared']);
    Reward::create(['label' => 'Lot A', 'season_id' => $season->id]);
    Reward::create(['label' => 'Lot B', 'season_id' => $season->id]);
    Reward::create(['label' => 'Lot C', 'season_id' => $season->id, 'status' => 'delivered']);
    Sponsor::create(['name' => 'Signé', 'tier' => 'gold', 'status' => 'signed']);
    Sponsor::create(['name' => 'Payé', 'tier' => 'gold', 'status' => 'paid']);
    // Lot 7 : une clé active muette depuis 90 jours ; ni la clé récente, ni la révoquée. Deux webhooks désactivés sur trois.
    ApiKey::factory()->create(['last_used_at' => now()->subDays(91)]);
    ApiKey::factory()->create(['last_used_at' => now()->subDays(89)]);
    ApiKey::factory()->create()->forceFill(['created_at' => now()->subDays(200), 'revoked_at' => now()])->save();
    Webhook::factory()->create();
    Webhook::factory()->count(2)->create(['enabled' => false]);
    Webhook::factory()->create(['enabled' => false, 'disabled_reason' => 'manual']); // coupé exprès : rien à décider
    // Revue des écrans : les six questions actives ci-dessus n'ont pas d'anglais ; celle-ci en a un et ne compte pas.
    // Deux paiements en attente ; aucune intégration n'est configurée en test, donc aucune en erreur.
    Question::factory()->translated('fr', 'en')->published()->create();
    Payment::factory()->count(2)->create(['status' => Payment::PENDING]);
    // Un paiement encaissé sans livraison est à rembourser ; ni le livré, ni le déjà remboursé.
    foreach ([[Payment::SUCCEEDED, null], [Payment::SUCCEEDED, now()], [Payment::REFUNDED, null]] as [$status, $delivered]) {
        Payment::factory()->create()->forceFill(['status' => $status, 'delivered_at' => $delivered])->save();
    }

    expect(app(Dashboard::class)->todo($role))->toBe($expected);

    $labels = [
        'questions' => 'question(s) à valider', 'reports' => 'signalement(s) ouvert(s)', 'duels' => 'duel(s) suspect(s)',
        'rewards' => 'lot(s) à attribuer', 'sponsors' => 'sponsor(s) signé(s) non payé(s)',
        'api_keys' => "clé(s) d'API inutilisée(s) depuis 90 jours", 'webhooks' => 'webhook(s) désactivé(s)',
        'translations' => 'question(s) à traduire en anglais', 'integrations' => 'intégration(s) en erreur',
        'payments' => 'paiement(s) en attente', 'refunds' => 'paiement(s) à rembourser', 'seasons' => 'saison(s) finie(s) à clore', 'tournaments' => 'tournoi(s) bloqué(s)',
    ];
    $this->actingAs(dbMember($role), 'admin');

    Livewire::test(TodoStats::class)
        ->assertSee(['À traiter', ...array_values(array_intersect_key($labels, $expected))])
        ->assertDontSee(array_values(array_diff_key($labels, $expected)));
})->with([
    'administrateur' => [AdminRole::Admin, [
        'questions' => 1, 'reports' => 2, 'duels' => 1, 'rewards' => 2, 'sponsors' => 1, 'api_keys' => 1, 'webhooks' => 2,
        'translations' => 6, 'integrations' => 0, 'payments' => 2, 'refunds' => 1, 'seasons' => 0, 'tournaments' => 0,
    ]],
    'valideur' => [AdminRole::Validator, ['questions' => 1, 'reports' => 2, 'translations' => 6]],
    'commercial' => [AdminRole::Sales, ['rewards' => 2, 'sponsors' => 1, 'payments' => 2, 'refunds' => 1, 'seasons' => 0, 'tournaments' => 0]],
    'support' => [AdminRole::Support, ['reports' => 2, 'duels' => 1, 'payments' => 2, 'refunds' => 1]],
]);

it('fait baisser un compteur dès que la ligne est traitée, sans attendre le cache', function () {
    $question = Question::factory()->create(['status' => 'pending']);
    $dashboard = app(Dashboard::class);
    expect($dashboard->todo(AdminRole::Validator)['questions'])->toBe(1);

    $question->update(['status' => 'published']);

    expect($dashboard->todo(AdminRole::Validator)['questions'])->toBe(0);
});

// --- J3 : revenus de la saison ---

it('additionne les sponsors payés de la saison en cours, et eux seuls', function () {
    $season = Season::forceCreate(['name' => 'Vodun', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17', 'status' => 'active']);
    $other = Season::forceCreate(['name' => 'Royaumes', 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-28', 'status' => 'draft']);
    Sponsor::create(['name' => 'B', 'tier' => 'silver', 'amount' => 300000, 'season_id' => $season->id, 'status' => 'paid']);
    Sponsor::create(['name' => 'D', 'tier' => 'bronze', 'amount' => 100000, 'season_id' => $season->id, 'status' => 'paid']);
    Sponsor::create(['name' => 'A', 'tier' => 'gold', 'amount' => 750000, 'season_id' => $season->id, 'status' => 'signed']);   // pas encore payé
    Sponsor::create(['name' => 'E', 'tier' => 'bronze', 'amount' => 100000, 'season_id' => $other->id, 'status' => 'paid']);    // autre saison

    expect(app(Dashboard::class)->revenue())->toBe(['season' => 'Vodun', 'sponsors' => 400000, 'trails' => 0, 'game' => 0, 'merchants' => 0, 'total' => 400000]);

    $this->actingAs(dbMember(AdminRole::Sales), 'admin');
    Livewire::test(RevenueStats::class)->assertSee(['Revenus de la saison', 'Sponsors encaissés', '400 000 FCFA', 'Vodun']);
});

it('affiche zéro sans saison en cours', function () {
    expect(app(Dashboard::class)->revenue())->toBe(['season' => null, 'sponsors' => 0, 'trails' => 0, 'game' => 0, 'merchants' => 0, 'total' => 0]);

    $this->actingAs(dbMember(), 'admin');
    Livewire::test(RevenueStats::class)->assertSee(['0 FCFA', 'Aucune saison en cours']);
});

it('réserve les revenus aux rôles qui ouvrent le module Sponsors', function (AdminRole $role, bool $visible) {
    $this->actingAs(dbMember($role), 'admin');

    expect(RevenueStats::canView())->toBe($visible);
})->with([
    [AdminRole::Admin, true],
    [AdminRole::Sales, true],
    [AdminRole::Validator, false],
    [AdminRole::Support, false],
]);
