<?php

use App\Enums\AdminRole;
use App\Filament\Resources\QuestionReports\Pages\ManageQuestionReports;
use App\Filament\Resources\Questions\Pages\ManageQuestions;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Player;
use App\Models\Question;
use App\Models\QuestionReport;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

// Lot 3, groupe C : module « Signalements » de l'administration (docs/plans/lot-3.md).

function rpMember(AdminRole $role = AdminRole::Validator): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

// Question signalée par $count joueurs différents.
function rpReported(int $count = 3, string $questionStatus = 'published', string $reportStatus = 'open', string $reason = 'Orthographe contestée'): Question
{
    $question = Question::factory()->translated('fr')->create(['status' => $questionStatus]);

    foreach (range(1, $count) as $i) {
        QuestionReport::create([
            'question_id' => $question->id, 'player_id' => Player::factory()->create()->id, 'reason' => $reason, 'status' => $reportStatus,
        ]);
    }

    return $question;
}

// --- Droits ---

it('ouvre le module au valideur, au support et à l\'administrateur', function (AdminRole $role, int $status) {
    $this->actingAs(rpMember($role), 'admin')->get('/admin/reports')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Validator, 200],
    [AdminRole::Support, 200],
    [AdminRole::Sales, 403],
]);

it('laisse le support classer sans suite, pas retirer une question', function () {
    $this->actingAs(rpMember(AdminRole::Support), 'admin');
    $question = rpReported();

    Livewire::test(ManageQuestionReports::class)
        ->assertActionHidden(TestAction::make('retire')->table($question))
        ->assertActionVisible(TestAction::make('dismiss')->table($question))
        ->callAction(TestAction::make('dismiss')->table($question));

    expect($question->reports()->where('status', 'open')->count())->toBe(0)
        ->and($question->refresh()->status)->toBe('published');
});

// --- C1 : liste ---

it('affiche une ligne par question signalée, avec les colonnes de la démo', function () {
    $reported = rpReported(3);
    $single = rpReported(1, reason: 'Demande d\'ajouter la source');
    $handled = rpReported(2, reportStatus: 'handled');
    $quiet = Question::factory()->translated('fr')->create();

    $this->actingAs(rpMember(), 'admin')
        ->get('/admin/reports')
        ->assertSeeInOrder(['Signalements', 'Date', 'Question', 'Motif', 'Signalé par', 'Statut'])
        ->assertSee(['3 joueurs', '1 joueur', '2 joueurs', 'Orthographe contestée', 'Ouvert', 'Traité'])
        ->assertSee("Demande d'ajouter la source")
        ->assertDontSee('Nouvelle question');

    Livewire::test(ManageQuestionReports::class)
        ->assertCanSeeTableRecords([$reported, $single, $handled])
        ->assertCanNotSeeTableRecords([$quiet])
        ->assertCountTableRecords(3);
});

it('filtre par statut', function () {
    $this->actingAs(rpMember(), 'admin');
    $open = rpReported(1);
    $handled = rpReported(1, reportStatus: 'handled');

    Livewire::test(ManageQuestionReports::class)
        ->filterTable('report_status', 'open')
        ->assertCanSeeTableRecords([$open])
        ->assertCanNotSeeTableRecords([$handled])
        ->filterTable('report_status', 'handled')
        ->assertCanSeeTableRecords([$handled])
        ->assertCanNotSeeTableRecords([$open]);
});

it('ne compte que les signalements ouverts quand une question déjà traitée est signalée à nouveau', function () {
    $question = rpReported(2, reportStatus: 'handled');
    QuestionReport::create(['question_id' => $question->id, 'player_id' => Player::factory()->create()->id, 'reason' => 'Nouvelle remarque', 'status' => 'open']);

    $this->actingAs(rpMember(), 'admin')
        ->get('/admin/reports')
        ->assertSee(['1 joueur', 'Nouvelle remarque', 'Ouvert'])
        ->assertDontSee(['2 joueurs', 'Orthographe contestée']);
});

// --- C2 : traitement ---

it('classe sans suite : signalements traités, question inchangée, une ligne au journal', function () {
    $this->actingAs($member = rpMember(), 'admin');
    $question = rpReported(3);
    $other = rpReported(1);

    Livewire::test(ManageQuestionReports::class)
        ->callAction(TestAction::make('dismiss')->table($question))
        ->assertNotified('Signalement classé sans suite.');

    $reports = $question->reports()->get();
    $log = AuditLog::where('action', 'question_report.handled')->sole();
    expect($reports->pluck('status')->unique()->all())->toBe(['handled'])
        ->and($reports->pluck('handled_by')->unique()->all())->toBe([$member->id])
        ->and($reports->first()->handled_at)->not->toBeNull()
        ->and($question->refresh()->status)->toBe('published')
        ->and($other->reports()->where('status', 'open')->count())->toBe(1)
        ->and($log->actor_id)->toBe((string) $member->id)
        ->and($log->subject_id)->toBe((string) $question->id)
        ->and($log->after)->toBe(['reports' => 3, 'decision' => 'dismissed']);
});

it('retire la question et traite ses signalements', function (string $questionStatus) {
    $this->actingAs(rpMember(), 'admin');
    $question = rpReported(3, $questionStatus);

    Livewire::test(ManageQuestionReports::class)
        ->callAction(TestAction::make('retire')->table($question))
        ->assertNotified('Question retirée du jeu et signalement traité.');

    expect($question->refresh()->status)->toBe('retired')
        ->and($question->reports()->where('status', 'open')->count())->toBe(0)
        ->and(AuditLog::where('action', 'question_report.handled')->sole()->after)->toBe(['reports' => 3, 'decision' => 'retired']);
})->with(['question publiée' => ['published'], 'question déjà suspendue par le seuil' => ['pending']]);

it('ne propose plus d\'action une fois les signalements traités', function () {
    $this->actingAs(rpMember(), 'admin');
    $question = rpReported(2, reportStatus: 'handled');

    Livewire::test(ManageQuestionReports::class)
        ->assertActionHidden(TestAction::make('retire')->table($question))
        ->assertActionHidden(TestAction::make('dismiss')->table($question));
});

it('republie par le module Questions une question suspendue par trois signalements', function () {
    $this->seed();
    $this->actingAs(rpMember(), 'admin');
    $question = rpReported(3, 'pending');

    Livewire::test(ManageQuestionReports::class)->callAction(TestAction::make('dismiss')->table($question));
    expect($question->refresh()->status)->toBe('pending');

    Livewire::test(ManageQuestions::class)->callAction(TestAction::make('validate')->table($question));
    expect($question->refresh()->status)->toBe('published');
});
