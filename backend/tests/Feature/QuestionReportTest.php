<?php

use App\Models\AuditLog;
use App\Models\Player;
use App\Models\Question;
use App\Services\Settings;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// Lot 2, tâche F6 : signaler une question.

beforeEach(function () {
    $this->seed();
    $this->freezeTime();
    QuestionFactory::playableBank();
});

/** Un joueur qui vient de répondre à la première question d'un duel. Tous les duels de test partagent leurs questions. */
function playerWhoAnswered(): array
{
    $duel = playingDuel();
    $questionId = play($duel, $duel->playerA)->assertOk()->json('data.position') ? $duel->questions()->first()->id : null;

    return [$duel->playerA, $questionId];
}

function reportQuestion(Player $player, mixed $questionId, mixed $reason = 'Orthographe contestée'): TestResponse
{
    return test()->actingAs($player, 'sanctum')->postJson('/api/v1/question-reports', ['question_id' => $questionId, 'reason' => $reason]);
}

it('enregistre le signalement d\'une question à laquelle le joueur a répondu', function () {
    [$player, $questionId] = playerWhoAnswered();

    reportQuestion($player, $questionId)->assertCreated()->assertExactJson(['data' => ['question_id' => $questionId, 'status' => 'open']]);

    expect((array) DB::table('question_reports')->sole(['question_id', 'player_id', 'reason', 'status', 'handled_by']))->toBe([
        'question_id' => $questionId, 'player_id' => $player->id, 'reason' => 'Orthographe contestée', 'status' => 'open', 'handled_by' => null,
    ])
        ->and(Question::find($questionId)->status)->toBe('published');
});

it('refuse le signalement d\'une question que le joueur n\'a pas jouée', function () {
    [$player, $questionId] = playerWhoAnswered();
    $unplayed = Question::where('id', '!=', $questionId)->orderByDesc('id')->value('id');

    reportQuestion($player, $unplayed)->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    reportQuestion(gamer(), $questionId)->assertStatus(403);

    expect(DB::table('question_reports')->count())->toBe(0);
});

it('ne laisse pas signaler une question simplement reçue, sans y avoir répondu', function () {
    $duel = playingDuel();
    $questionId = ask($duel, $duel->playerA)->json('data.question_id');

    reportQuestion($duel->playerA, $questionId)->assertStatus(403);
});

it('refuse un second signalement de la même question par le même joueur', function () {
    [$player, $questionId] = playerWhoAnswered();
    reportQuestion($player, $questionId)->assertCreated();

    reportQuestion($player, $questionId, 'Autre motif, même question')->assertStatus(409)->assertJsonPath('error.code', 'conflict');

    expect(DB::table('question_reports')->count())->toBe(1);
});

it('refuse un signalement mal formé', function (mixed $questionId, mixed $reason, string $field) {
    [$player, $played] = playerWhoAnswered();

    reportQuestion($player, $questionId === 'jouée' ? $played : $questionId, $reason)
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => [$field]]]);
})->with([
    'question inconnue' => [999999, 'Orthographe contestée', 'question_id'],
    'question absente' => [null, 'Orthographe contestée', 'question_id'],
    'motif trop court' => ['jouée', 'bof', 'reason'],
    'motif trop long' => ['jouée', str_repeat('a', 201), 'reason'],
    'motif absent' => ['jouée', null, 'reason'],
]);

it('remet la question à valider au troisième signalement ouvert, et l\'écrit au journal', function () {
    $questionId = null;
    foreach (range(1, 2) as $i) {
        [$player, $questionId] = playerWhoAnswered();
        reportQuestion($player, $questionId)->assertCreated();
    }
    expect(Question::find($questionId)->status)->toBe('published')
        ->and(AuditLog::where('action', 'question.suspended')->count())->toBe(0);

    [$third] = playerWhoAnswered();
    reportQuestion($third, $questionId)->assertCreated();

    $entry = AuditLog::where('action', 'question.suspended')->sole();
    expect(Question::find($questionId)->status)->toBe('pending')
        ->and($entry->only(['actor_id', 'subject_type', 'subject_id', 'before']))->toBe([
            'actor_id' => null, 'subject_type' => 'question', 'subject_id' => (string) $questionId, 'before' => ['status' => 'published'],
        ])
        ->and($entry->after)->toMatchArray(['status' => 'pending', 'open_reports' => 3])
        ->and(AuditLog::where('action', 'question.updated')->count())->toBe(0);
});

it('ne compte pas les signalements déjà traités', function () {
    [$first, $questionId] = playerWhoAnswered();
    [$second] = playerWhoAnswered();
    [$third] = playerWhoAnswered();
    reportQuestion($first, $questionId);
    reportQuestion($second, $questionId);
    DB::table('question_reports')->update(['status' => 'handled']); // le valideur les a traités

    reportQuestion($third, $questionId)->assertCreated();

    expect(Question::find($questionId)->status)->toBe('published');
});

it('accepte encore un signalement sur une question déjà remise à valider, sans nouvelle ligne au journal', function () {
    $players = collect(range(1, 4))->map(fn () => playerWhoAnswered());
    $questionId = $players[0][1];

    $players->each(fn (array $pair) => reportQuestion($pair[0], $questionId)->assertCreated());

    expect(DB::table('question_reports')->count())->toBe(4)
        ->and(AuditLog::where('action', 'question.suspended')->count())->toBe(1);
});

it('lit le seuil dans les réglages', function () {
    app(Settings::class)->set('reports.suspend_after', 1);
    [$player, $questionId] = playerWhoAnswered();

    reportQuestion($player, $questionId)->assertCreated();

    expect(Question::find($questionId)->status)->toBe('pending');
});

it('exige un jeton', function () {
    $this->postJson('/api/v1/question-reports', ['question_id' => 1, 'reason' => 'Orthographe contestée'])->assertStatus(401);
});
