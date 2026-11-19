<?php

use App\Models\Question;
use App\Services\QuestionDraw;
use App\Services\Settings;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

// Lot 2, groupe B : tirage des questions d'un duel.

function drawQuestion(array $attributes = [], array $locales = ['fr', 'en']): Question
{
    return Question::factory()->published()->translated(...$locales)->create($attributes);
}

/** @param list<int> $ids */
function drawn(array $ids): Collection
{
    return Question::findMany($ids);
}

function mixOf(array $ids): array
{
    return drawn($ids)->countBy('difficulty')->sortKeys()->all();
}

// --- B1 : règles du tirage ---

it('tire 7 questions distinctes, dans 4 thèmes au moins, avec 2 faciles, 3 moyennes et 2 difficiles', function (int $seed) {
    QuestionFactory::playableBank();
    $draw = app(QuestionDraw::class);

    $ids = $draw->draw($seed, ['fr']);

    expect($ids)->toHaveCount(7)
        ->and(array_unique($ids))->toHaveCount(7)
        ->and(drawn($ids)->pluck('theme')->unique()->count())->toBeGreaterThanOrEqual(4)
        ->and(mixOf($ids))->toBe([1 => 2, 2 => 3, 3 => 2])
        ->and($draw->level)->toBe(QuestionDraw::STRICT);
})->with([1, 2, 3, 42, 2026, PHP_INT_MAX]);

it('ne sert que des questions publiées, valides aujourd\'hui, de l\'édition du pays', function () {
    QuestionFactory::playableBank();
    $excluded = collect([
        drawQuestion(['status' => 'draft']),
        drawQuestion(['status' => 'pending']),
        drawQuestion(['status' => 'retired']),
        drawQuestion(['valid_until' => now()->subDay()]),
        drawQuestion(['valid_from' => now()->addDays(2)]),
        drawQuestion(['country' => 'TG']),
        tap(drawQuestion())->delete(),
    ])->pluck('id');

    $served = collect(range(1, 25))->flatMap(fn (int $seed) => app(QuestionDraw::class)->draw($seed, ['fr']));

    expect($served->intersect($excluded)->all())->toBe([]);
});

it('compte les jours de validité à l\'heure de Cotonou', function () {
    // 31 décembre, 23 h 30 en temps universel : il est déjà le 1er janvier à Cotonou.
    $this->travelTo('2026-12-31 23:30:00');

    foreach (range(1, 7) as $i) {
        drawQuestion(['valid_from' => '2027-01-01']);
    }
    $expired = drawQuestion(['valid_until' => '2026-12-31']);

    $ids = app(QuestionDraw::class)->draw(1, ['fr']);

    expect($ids)->toHaveCount(7)->not->toContain($expired->id);
});

it('vise 40 % de questions de l\'événement de la saison', function (int $seed) {
    QuestionFactory::playableBank();
    $themes = config('duel.themes');
    foreach ([1, 1, 2, 2, 3, 3] as $index => $difficulty) {
        drawQuestion(['event' => 'vodun_days', 'difficulty' => $difficulty, 'theme' => $themes[$index]]);
    }
    $draw = app(QuestionDraw::class);

    $ids = $draw->draw($seed, ['fr'], 'vodun_days');

    expect(drawn($ids)->where('event', 'vodun_days'))->toHaveCount(3) // 40 % de 7, arrondi
        ->and(mixOf($ids))->toBe([1 => 2, 2 => 3, 3 => 2])
        ->and($draw->level)->toBe(QuestionDraw::STRICT);
})->with([1, 2, 3, 4, 5]);

it('lit le nombre de questions, la répartition et le nombre de thèmes dans les réglages', function () {
    QuestionFactory::playableBank();
    $settings = app(Settings::class);
    $settings->set('duel.questions', 5);
    $settings->set('duel.mix', [3, 1, 1]);
    $settings->set('duel.min_themes', 5);

    $ids = app(QuestionDraw::class)->draw(7, ['fr']);

    expect(mixOf($ids))->toBe([1 => 3, 2 => 1, 3 => 1])
        ->and(drawn($ids)->pluck('theme')->unique())->toHaveCount(5);
});

// --- B2 : reproductibilité ---

it('redonne le même tirage, dans le même ordre, pour la même graine', function () {
    QuestionFactory::playableBank();

    $first = app(QuestionDraw::class)->draw(20261228, ['fr'], 'vodun_days');
    $second = app(QuestionDraw::class)->draw(20261228, ['fr'], 'vodun_days');

    expect($second)->toBe($first);
});

it('donne des tirages différents pour des graines différentes', function () {
    QuestionFactory::playableBank();

    $draws = collect(range(1, 8))->map(fn (int $seed) => implode(',', app(QuestionDraw::class)->draw($seed, ['fr'])));

    expect($draws->unique()->count())->toBeGreaterThan(4);
});

// --- B3 : langues ---

it('ne sert jamais une question non traduite dans la langue du joueur', function () {
    QuestionFactory::playableBank();
    $frenchOnly = collect(range(1, 6))->map(fn () => drawQuestion(locales: ['fr'])->id);

    $english = collect(range(1, 25))->flatMap(fn (int $seed) => app(QuestionDraw::class)->draw($seed, ['en']));
    $french = collect(range(1, 25))->flatMap(fn (int $seed) => app(QuestionDraw::class)->draw($seed, ['fr']));

    expect($english->intersect($frenchOnly)->all())->toBe([])
        ->and($french->intersect($frenchOnly))->not->toBeEmpty(); // elles restent servies en français
});

it('ne garde, pour un duel entre un joueur fr et un joueur en, que les questions traduites dans les deux langues', function () {
    QuestionFactory::playableBank();
    $oneLanguage = collect([drawQuestion(locales: ['fr']), drawQuestion(locales: ['en']), drawQuestion(locales: [])])->pluck('id');

    $served = collect(range(1, 25))->flatMap(fn (int $seed) => app(QuestionDraw::class)->draw($seed, ['fr', 'en']));

    expect($served->intersect($oneLanguage)->all())->toBe([]);
});

// --- B4 : replis ---

it('renonce d\'abord à la part d\'événement quand elle empêche d\'atteindre 4 thèmes', function (int $seed) {
    // Les questions de l'événement sont toutes du même thème et occupent les cases faciles :
    // les prendre en priorité ne laisse que 3 thèmes.
    foreach ([1, 1, 2] as $difficulty) {
        drawQuestion(['event' => 'vodun_days', 'theme' => 'heritage', 'difficulty' => $difficulty]);
    }
    drawQuestion(['theme' => 'public_rites', 'difficulty' => 1]);
    drawQuestion(['theme' => 'languages', 'difficulty' => 1]);
    foreach (['history', 'history', 'gastronomy', 'gastronomy'] as $theme) {
        drawQuestion(['theme' => $theme, 'difficulty' => 2]);
    }
    drawQuestion(['theme' => 'history', 'difficulty' => 3]);
    drawQuestion(['theme' => 'history', 'difficulty' => 3]);
    $draw = app(QuestionDraw::class);

    $ids = $draw->draw($seed, ['fr'], 'vodun_days');

    expect($draw->level)->toBe(QuestionDraw::WITHOUT_EVENT_SHARE)
        ->and(drawn($ids)->pluck('theme')->unique()->count())->toBeGreaterThanOrEqual(4)
        ->and(mixOf($ids))->toBe([1 => 2, 2 => 3, 3 => 2]);
})->with([1, 2, 3, 4, 5, 6]);

it('renonce ensuite aux 4 thèmes quand la banque n\'en a que 3, en gardant la répartition', function () {
    foreach (['heritage', 'history', 'geography'] as $theme) {
        foreach ([1, 2, 3] as $difficulty) {
            drawQuestion(['theme' => $theme, 'difficulty' => $difficulty]);
        }
    }
    $draw = app(QuestionDraw::class);

    $ids = $draw->draw(3, ['fr']);

    expect($draw->level)->toBe(QuestionDraw::WITHOUT_MIN_THEMES)
        ->and($ids)->toHaveCount(7)
        ->and(mixOf($ids))->toBe([1 => 2, 2 => 3, 3 => 2]);
});

it('renonce enfin à la répartition quand une difficulté manque', function () {
    foreach (config('duel.themes') as $theme) {
        drawQuestion(['theme' => $theme, 'difficulty' => 1]);
        drawQuestion(['theme' => $theme, 'difficulty' => 2]);
    }
    $draw = app(QuestionDraw::class);

    $ids = $draw->draw(3, ['fr']);

    expect($draw->level)->toBe(QuestionDraw::WITHOUT_MIX)
        ->and($ids)->toHaveCount(7)
        ->and(array_unique($ids))->toHaveCount(7);
});

it('répond 503 quand moins de 7 questions sont servables', function () {
    foreach (range(1, 6) as $i) {
        drawQuestion();
    }
    drawQuestion(['status' => 'pending']); // la septième n'est pas publiée

    expect(fn () => app(QuestionDraw::class)->draw(1, ['fr']))->toThrow(ServiceUnavailableHttpException::class);
});

it('répond 503 quand la banque suffit en français mais pas dans les deux langues du duel', function () {
    foreach (range(1, 7) as $i) {
        drawQuestion(locales: ['fr']);
    }

    expect(app(QuestionDraw::class)->draw(1, ['fr']))->toHaveCount(7);
    expect(fn () => app(QuestionDraw::class)->draw(1, ['fr', 'en']))->toThrow(ServiceUnavailableHttpException::class);
});
