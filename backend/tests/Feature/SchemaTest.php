<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Insère une ligne avec les horodatages et renvoie son identifiant.
function row(string $table, array $values): int|string
{
    $values += ['created_at' => now(), 'updated_at' => now()];

    if (isset($values['id'])) {
        DB::table($table)->insert($values);

        return $values['id'];
    }

    return DB::table($table)->insertGetId($values);
}

function aPlayer(): string
{
    return row('players', ['id' => (string) Str::ulid(), 'nickname' => 'Koffi_229', 'city' => 'Ouidah']);
}

function anAdmin(string $email = 'equipe@example.test'): int
{
    return row('admin_users', ['name' => 'Équipe', 'email' => $email, 'password' => 'x', 'role' => 'admin']);
}

function aQuestion(): int
{
    return row('questions', ['theme' => 'histoire', 'difficulty' => 1, 'correct_index' => 0, 'author_id' => anAdmin()]);
}

function aSeason(): int
{
    return row('seasons', ['name' => 'Test', 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-31']);
}

function aDuel(string $player): string
{
    return row('duels', ['id' => (string) Str::ulid(), 'mode' => 'async', 'player_a_id' => $player, 'seed' => 42]);
}

it('crée les 18 tables du MVP', function () {
    foreach ([
        'players', 'seasons', 'questions', 'question_translations', 'duels', 'duel_questions', 'duel_answers',
        'city_scores', 'cards', 'card_translations', 'player_cards', 'question_reports', 'cheat_flags',
        'sponsors', 'rewards', 'admin_users', 'audit_logs', 'settings',
    ] as $table) {
        expect(Schema::hasTable($table))->toBeTrue("table {$table} absente");
    }

    expect(Schema::hasTable('users'))->toBeFalse();
});

it('applique les valeurs par défaut', function () {
    $player = DB::table('players')->find(aPlayer());
    expect($player->country)->toBe('BJ')
        ->and($player->locale)->toBe('fr')
        ->and($player->elo)->toBe(1200)
        ->and($player->streak_days)->toBe(0)
        ->and($player->status)->toBe('active')
        ->and($player->phone)->toBeNull();

    $question = DB::table('questions')->find(aQuestion());
    expect($question->status)->toBe('draft')
        ->and($question->country)->toBe('BJ')
        ->and($question->plays_count)->toBe(0)
        ->and($question->correct_count)->toBe(0);

    $duel = DB::table('duels')->find(aDuel($player->id));
    expect($duel->state)->toBe('searching')->and($duel->score_a)->toBe(0)->and($duel->score_b)->toBe(0);

    expect(DB::table('admin_users')->where('email', 'equipe@example.test')->value('status'))->toBe('invited')
        ->and(DB::table('seasons')->find(aSeason())->status)->toBe('draft');

    $sponsor = DB::table('sponsors')->find(row('sponsors', ['name' => 'Marque', 'tier' => 'gold']));
    expect($sponsor->status)->toBe('prospect')->and($sponsor->currency)->toBe('XOF');
});

it('refuse les doublons', function (Closure $insertTwice) {
    expect($insertTwice)->toThrow(QueryException::class);
})->with([
    'admin_users.email' => [fn () => [anAdmin('a@example.test'), anAdmin('a@example.test')]],
    'settings.key' => [fn () => [row('settings', ['key' => 'k', 'value' => '1']), row('settings', ['key' => 'k', 'value' => '2'])]],
    'cards.code' => [fn () => [row('cards', ['code' => 'c', 'icon' => 'c']), row('cards', ['code' => 'c', 'icon' => 'c'])]],
    'question_translations (question, langue)' => [function () {
        $t = ['question_id' => aQuestion(), 'locale' => 'fr', 'prompt' => '?', 'answers' => '["a","b","c","d"]'];
        row('question_translations', $t);
        row('question_translations', $t);
    }],
    'duel_answers (duel, joueur, position)' => [function () {
        $player = aPlayer();
        $a = ['duel_id' => aDuel($player), 'player_id' => $player, 'position' => 1, 'elapsed_ms' => 1200];
        row('duel_answers', $a);
        row('duel_answers', $a);
    }],
    'city_scores (saison, ville)' => [function () {
        $s = ['season_id' => aSeason(), 'city' => 'Ouidah'];
        row('city_scores', $s);
        row('city_scores', $s);
    }],
    'player_cards (joueur, carte)' => [function () {
        $pc = ['player_id' => aPlayer(), 'card_id' => row('cards', ['code' => 'c', 'icon' => 'c']), 'earned_at' => now()];
        row('player_cards', $pc);
        row('player_cards', $pc);
    }],
    'question_reports (question, joueur)' => [function () {
        $r = ['question_id' => aQuestion(), 'player_id' => aPlayer(), 'reason' => 'erreur'];
        row('question_reports', $r);
        row('question_reports', $r);
    }],
]);

it('prévoit la suppression logique sur les données de jeu', function (string $table) {
    expect(Schema::hasColumn($table, 'deleted_at'))->toBeTrue();
})->with(['players', 'questions', 'duels']);

it('accepte un identifiant ULID pour les jetons des joueurs', function () {
    DB::table('personal_access_tokens')->insert([
        'tokenable_type' => 'player', 'tokenable_id' => aPlayer(), 'name' => 'jeu', 'token' => str_repeat('a', 64),
    ]);

    expect(DB::table('personal_access_tokens')->count())->toBe(1);
});

it('interdit de modifier ou de supprimer le journal d\'audit', function (Closure $change) {
    DB::table('audit_logs')->insert(['action' => 'test.created']);

    expect($change)->toThrow(QueryException::class, 'append-only');
})->with([
    'modification' => [fn () => DB::table('audit_logs')->update(['action' => 'falsifié'])],
    'suppression' => [fn () => DB::table('audit_logs')->delete()],
    'vidage' => [fn () => DB::statement('TRUNCATE audit_logs')],
]);

it('charge les données de départ sans doublon', function () {
    $this->seed();
    $this->seed();

    expect(DB::table('cards')->count())->toBe(14)
        ->and(DB::table('cards')->where('exclusive', true)->pluck('code')->sort()->values()->all())->toBe(['ananas', 'arbre', 'arbre_retour', 'recade'])
        ->and(DB::table('card_translations')->count())->toBe(28)
        ->and(DB::table('cards')->where('code', 'arbre_retour')->value('icon'))->toBe('arbre')
        ->and(DB::table('settings')->count())->toBe(36); // dont legal.rules et legal.privacy (migration du 7 décembre)

    $setting = fn (string $key) => json_decode(DB::table('settings')->where('key', $key)->value('value'), true);
    expect($setting('duel.questions'))->toBe(7)
        ->and($setting('duel.seconds'))->toBe(8)
        ->and($setting('duel.points'))->toBe(100)
        ->and($setting('duel.bonus_max'))->toBe(50)
        ->and($setting('duel.min_ms'))->toBe(400)
        ->and($setting('quality.rate_high'))->toBe(95)
        ->and($setting('quality.rate_low'))->toBe(10)
        ->and($setting('locales'))->toBe(['fr']) // français seul au lancement (revue du 9 décembre)
        ->and($setting('maintenance'))->toBeFalse()
        ->and(array_filter($setting('features')))->toBe([]);

    $season = DB::table('seasons')->sole();
    expect($season->name)->toBe('Vodun')
        ->and($season->starts_on)->toBe('2026-12-28')
        ->and($season->ends_on)->toBe('2027-01-17')
        ->and($season->status)->toBe('scheduled');
});

it('ne remet pas à zéro un réglage déjà modifié', function () {
    $this->seed();
    DB::table('settings')->where('key', 'duel.seconds')->update(['value' => '10']);
    $this->seed();

    expect(DB::table('settings')->where('key', 'duel.seconds')->value('value'))->toBe('10');
});

it('crée un compte admin actif par la commande, avec mot de passe haché et trace au journal', function () {
    $this->artisan('admin:create', ['email' => 'Gislain@Example.test'])
        ->expectsQuestion('Mot de passe (12 caractères au moins)', 'un-mot-de-passe-long')
        ->expectsQuestion('Confirmer le mot de passe', 'un-mot-de-passe-long')
        ->assertSuccessful();

    $admin = DB::table('admin_users')->sole();
    expect($admin->email)->toBe('gislain@example.test')
        ->and($admin->role)->toBe('admin')
        ->and($admin->status)->toBe('active')
        ->and(Hash::check('un-mot-de-passe-long', $admin->password))->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'admin_user.created')->value('subject_id'))->toBe((string) $admin->id);
});

it('refuse un mot de passe trop court', function () {
    $this->artisan('admin:create', ['email' => 'gislain@example.test'])
        ->expectsQuestion('Mot de passe (12 caractères au moins)', 'court')
        ->assertFailed();

    expect(DB::table('admin_users')->count())->toBe(0);
});
