<?php

use App\Services\Streak;

// Lot 2, tâche E4 : la série de jours, règle par règle.
// Semaine de référence : lundi 28 décembre 2026 au dimanche 3 janvier 2027. Le jour joué est le jeudi 31.

it('calcule la série après le défi du jour', function (?string $last, int $streak, ?string $joker, array $expected) {
    expect(Streak::after($last, $streak, $joker, '2026-12-31', jokersPerWeek: 1))->toBe($expected);
})->with([
    'premier défi' => [null, 0, null, [1, null]],
    'joué hier : la série continue' => ['2026-12-30', 4, null, [5, null]],
    'déjà joué aujourd\'hui : rien ne change' => ['2026-12-31', 4, null, [4, null]],
    'un jour manqué, joker disponible : la série continue, le joker est pris' => ['2026-12-29', 4, null, [5, '2026-12-31']],
    'un jour manqué, joker déjà pris lundi : la série casse' => ['2026-12-29', 4, '2026-12-28', [1, '2026-12-28']],
    'un jour manqué, joker pris dimanche dernier : il est de nouveau disponible' => ['2026-12-29', 4, '2026-12-27', [5, '2026-12-31']],
    'deux jours manqués : la série casse, même avec un joker' => ['2026-12-28', 4, null, [1, null]],
    'longue absence' => ['2026-11-01', 30, null, [1, null]],
]);

it('ne rattrape rien quand le réglage ne donne aucun joker', function () {
    expect(Streak::after('2026-12-29', 4, null, '2026-12-31', jokersPerWeek: 0))->toBe([1, null])
        ->and(Streak::jokerAvailable(null, '2026-12-31', jokersPerWeek: 0))->toBeFalse();
});

it('affiche la série en cours, et zéro dès qu\'elle ne peut plus être sauvée', function (?string $last, ?string $joker, int $expected) {
    expect(Streak::current($last, 4, $joker, '2026-12-31', jokersPerWeek: 1))->toBe($expected);
})->with([
    'jamais joué' => [null, null, 0],
    'joué aujourd\'hui' => ['2026-12-31', null, 4],
    'joué hier : encore à jouer aujourd\'hui' => ['2026-12-30', null, 4],
    'un jour manqué, joker disponible : encore sauvable' => ['2026-12-29', null, 4],
    'un jour manqué, joker déjà pris cette semaine' => ['2026-12-29', '2026-12-28', 0],
    'deux jours manqués' => ['2026-12-28', null, 0],
]);

it('rend le joker le lundi suivant', function (string $day, bool $available) {
    expect(Streak::jokerAvailable('2026-12-30', $day, jokersPerWeek: 1))->toBe($available);
})->with([
    'le lendemain' => ['2026-12-31', false],
    'le dimanche de la même semaine' => ['2027-01-03', false],
    'le lundi suivant' => ['2027-01-04', true],
]);
