<?php

use App\Enums\AdminRole;
use App\Filament\Pages\ManageTranslations;
use App\Filament\Resources\Coupons\Pages\ManageCoupons;
use App\Filament\Resources\QuestionReports\Pages\ManageQuestionReports;
use App\Models\AdminUser;
use App\Models\Coupon;
use App\Models\Player;
use App\Models\Question;
use App\Models\QuestionReport;
use App\Services\Coupons;
use App\Services\Merchants;
use App\Services\QuestionImporter;
use App\Services\QuestionWorkflow;
use Filament\Actions\Testing\TestAction;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

// Corrections issues de la revue complète du 6 décembre 2026 : contenu, signalements, coupons, planification.
// Un test par défaut trouvé ; les aides sont propres à ce fichier (préfixe rfc).

function rfcMember(AdminRole $role = AdminRole::Validator): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

function rfcFormData(): array
{
    return [
        'fr' => ['prompt' => 'Quelle est la capitale officielle du Bénin ?', 'answers' => ['Cotonou', 'Porto-Novo', 'Abomey', 'Parakou'], 'explanation' => null],
        'en' => ['prompt' => null, 'answers' => [null, null, null, null], 'explanation' => null],
        'correct_number' => 2, 'theme' => 'geography', 'event' => null, 'difficulty' => 1, 'source' => 'Constitution du Bénin',
    ];
}

// --- 1. Relecture par une autre personne que la dernière qui a écrit ---

it('refuse la validation à celui qui a modifié la question d\'un autre, la laisse à une troisième personne', function () {
    [$a, $b, $c] = [rfcMember(), rfcMember(), rfcMember()];
    $workflow = app(QuestionWorkflow::class);
    $question = $workflow->save(null, rfcFormData(), $a);
    $workflow->submit($question);

    $workflow->save($question->refresh(), rfcFormData(), $b); // repasse en Brouillon
    $workflow->submit($question->refresh());
    $question->refresh();

    expect($question->status)->toBe('pending')
        ->and($question->last_edited_by)->toBe($b->id)
        ->and($b->can('validate', $question))->toBeFalse()
        ->and($a->can('validate', $question))->toBeFalse() // l'auteur reste exclu
        ->and($c->can('validate', $question))->toBeTrue()
        ->and(fn () => $workflow->publish($question, $b))->toThrow(DomainException::class);

    expect($question->refresh()->status)->toBe('pending');
    $workflow->publish($question, $c);
    expect($question->refresh()->status)->toBe('published');
});

it('note comme dernier éditeur celui qui traduit une question à valider', function () {
    $question = Question::factory()->translated('fr')->create(['status' => 'pending']);
    $this->actingAs($translator = rfcMember(), 'admin');

    Livewire::test(ManageTranslations::class)
        ->callAction(TestAction::make('translate')->table($question), [
            'prompt' => 'What is the official capital of Benin?', 'answers' => ['Cotonou', 'Porto-Novo', 'Abomey', 'Parakou'],
        ])
        ->assertHasNoFormErrors();

    expect($question->refresh()->last_edited_by)->toBe($translator->id)
        ->and($translator->can('validate', $question))->toBeFalse()
        ->and(rfcMember()->can('validate', $question))->toBeTrue();
});

it('ne note pas d\'éditeur sur la traduction d\'une question déjà publiée', function () {
    $question = Question::factory()->published()->translated('fr')->create();
    $this->actingAs(rfcMember(), 'admin');

    Livewire::test(ManageTranslations::class)
        ->callAction(TestAction::make('translate')->table($question), [
            'prompt' => 'Prompt?', 'answers' => ['A', 'B', 'C', 'D'],
        ]);

    expect($question->refresh()->last_edited_by)->toBeNull();
});

// --- 2. « Retirer la question » sur une question qui n'est plus en jeu ---

it('ne propose pas de retirer une question signalée déjà retirée ou en brouillon', function (string $status) {
    $question = Question::factory()->translated('fr')->create(['status' => $status]);
    QuestionReport::create(['question_id' => $question->id, 'player_id' => Player::factory()->create()->id, 'reason' => 'Faute', 'status' => 'open']);
    $this->actingAs(rfcMember(), 'admin');

    Livewire::test(ManageQuestionReports::class)
        ->assertActionHidden(TestAction::make('retire')->table($question))
        ->assertActionVisible(TestAction::make('dismiss')->table($question));
})->with(['retirée' => ['retired'], 'brouillon' => ['draft']]);

// --- 3. Filtre des coupons sur le statut affiché ---

it('filtre les coupons sur le statut affiché, expiré compris', function () {
    $this->travelTo('2027-01-03 12:00:00');
    $merchant = app(Merchants::class)->create(['name' => 'Commerce exemple 1', 'city' => 'Ouidah', 'tier' => 'partner', 'qr_code' => 'OUI-001']);
    $coupon = fn (string $code, string $expires, string $status = 'active'): Coupon => tap(
        app(Coupons::class)->save(null, ['code' => $code, 'merchant_id' => $merchant->id, 'max_uses' => 10, 'expires_on' => $expires, 'discount' => 'Remise']),
        fn (Coupon $c) => $c->forceFill(['status' => $status])->saveQuietly(),
    );
    $active = $coupon('ACTIF', '2027-01-17');
    $suspended = $coupon('SUSPENDU', '2027-01-17', 'suspended');
    $expired = $coupon('EXPIRE', '2027-01-02');
    $lastDay = $coupon('DERNIER-JOUR', '2027-01-03');
    $this->actingAs(rfcMember(AdminRole::Sales), 'admin');

    Livewire::test(ManageCoupons::class)
        ->filterTable('status', 'active')
        ->assertCanSeeTableRecords([$active, $lastDay])->assertCanNotSeeTableRecords([$expired, $suspended])
        ->filterTable('status', 'suspended')
        ->assertCanSeeTableRecords([$suspended])->assertCanNotSeeTableRecords([$active, $expired])
        ->filterTable('status', 'expired')
        ->assertCanSeeTableRecords([$expired])->assertCanNotSeeTableRecords([$active, $suspended, $lastDay]);
});

// --- 4 à 6. Import : canevas Excel et JSON ---

function rfcCanevas(array $values, string $sheetName = 'Questions'): string
{
    $reader = new Reader;
    $reader->open(base_path('../contenu/questions/canevas-questions.xlsx'));
    foreach ($reader->getSheetIterator() as $sheet) {
        if ($sheet->getName() === 'Questions') {
            foreach ($sheet->getRowIterator() as $row) {
                $headers = $row->toArray();
                break;
            }
        }
    }
    $reader->close();

    $path = tempnam(sys_get_temp_dir(), 'canevas').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->getCurrentSheet()->setName($sheetName);
    $writer->addRow(Row::fromValues($headers));
    // Une date porte un format de date, comme une case qu'Excel a convertie : OpenSpout la relit en DateTimeImmutable.
    $writer->addRow(new Row(array_map(fn ($header) => ($values[$header] ?? null) instanceof DateTimeInterface
        ? Cell::fromValue($values[$header], (new Style)->setFormat('mmmm yyyy'))
        : Cell::fromValue($values[$header] ?? null), $headers)));
    $writer->close();

    return $path;
}

function rfcCanevasRow(array $overrides = []): array
{
    return $overrides + [
        'ref' => 'canevas-001', 'theme' => 'Histoire', 'difficulte' => 2, 'bonne_reponse' => 1,
        'source' => 'Archives nationales, 2026', 'fr_enonce' => 'Quand le Dahomey devient-il indépendant ?',
        'fr_reponse_1' => 'A', 'fr_reponse_2' => 'B', 'fr_reponse_3' => 'C', 'fr_reponse_4' => 'D',
    ];
}

it('importe une case date et une ref numérique du canevas comme du texte', function () {
    AdminUser::factory()->create(['email' => 'auteur@example.test']);
    $file = rfcCanevas(rfcCanevasRow(['ref' => 1960, 'fr_reponse_1' => new DateTimeImmutable('1960-08-01'), 'source' => 2026]));

    $this->artisan('questions:import', ['file' => $file, '--author' => 'auteur@example.test'])->assertSuccessful();

    $question = Question::with('fr')->sole();
    expect($question->ref)->toBe('1960')
        ->and($question->source)->toBe('2026')
        ->and($question->difficulty)->toBe(2)
        ->and($question->fr->answers[0])->toBe('01/08/1960');
});

it('refuse un canevas sans feuille « Questions »', function () {
    $file = rfcCanevas(rfcCanevasRow(), 'Feuille1');

    expect(fn () => app(QuestionImporter::class)->import($file, AdminUser::factory()->create()))
        ->toThrow(ValidationException::class, 'Questions');
});

it('traite un « en » vide du JSON comme une question sans anglais', function (mixed $en) {
    $path = tempnam(sys_get_temp_dir(), 'questions');
    file_put_contents($path, '[{"ref":"json-001","bonne_reponse":1,"theme":"Histoire","difficulte":1,"source":"Archives",'
        .'"fr":{"enonce":"Énoncé ?","reponses":["A","B","C","D"]},"en":'.$en.'}]');

    expect(app(QuestionImporter::class)->import($path, AdminUser::factory()->create()))->toBe(['created' => 1, 'skipped' => 0])
        ->and(Question::sole()->translations()->pluck('locale')->all())->toBe(['fr']);
})->with(['objet vide' => ['{}'], 'liste vide' => ['[]']]);

// --- 7. Verrous de planification d'une durée bornée ---

it('borne le verrou de chaque tâche planifiée', function (string $command, int $minutes) {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, $command));

    expect($event->withoutOverlapping)->toBeTrue()->and($event->expiresAt)->toBe($minutes);
})->with([
    ['seasons:activate-due', 10],
    ['payments:expire', 10],
    ['backup:run', 60],
    ['model:prune', 60],
]);
