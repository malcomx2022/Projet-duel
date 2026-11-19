<?php

use App\Services\Scoring;

// Lot 2, tâche C3 : une ligne par règle, valeurs calculées à la main.
// Réglages du lancement : 100 points, bonus maximal de 50, 8 000 ms par question, pas de bonus sous 400 ms.

it('calcule les points d\'une réponse', function (bool $correct, int $elapsedMs, int $expected) {
    expect(Scoring::points($correct, $elapsedMs, base: 100, bonusMax: 50, limitMs: 8000, minMs: 400))->toBe($expected);
})->with([
    'mauvaise réponse, même rapide' => [false, 1000, 0],
    'bonne réponse instantanée : trop rapide pour le bonus' => [true, 0, 100],
    'bonne réponse à 399 ms : toujours sans bonus' => [true, 399, 100],
    'bonne réponse à 400 ms : 50 × 7600 / 8000 = 47,5 → 47' => [true, 400, 147],
    'bonne réponse à 1 s : 50 × 7000 / 8000 = 43,75 → 43' => [true, 1000, 143],
    'bonne réponse à 3,04 s : 50 × 4960 / 8000 = 31' => [true, 3040, 131],
    'bonne réponse à mi-temps : 25' => [true, 4000, 125],
    'bonne réponse à 7,999 s : 50 / 8000 → 0' => [true, 7999, 100],
    'bonne réponse à 8 s pile : plus de bonus' => [true, 8000, 100],
    'bonne réponse dans la tolérance de réseau : pas de bonus' => [true, 8600, 100],
]);

it('lit la base et le bonus dans ses paramètres, pas dans le code', function () {
    expect(Scoring::points(true, 5000, base: 200, bonusMax: 100, limitMs: 10000, minMs: 0))->toBe(250);
});

it('calcule la variation de niveau Elo, K = 32', function (int $eloA, int $eloB, float $resultA, array $expected) {
    expect(Scoring::elo($eloA, $eloB, $resultA, 32))->toBe($expected);
})->with([
    'niveaux égaux, A gagne : 32 × (1 − 0,5)' => [1200, 1200, 1.0, [16, -16]],
    'niveaux égaux, A perd' => [1200, 1200, 0.0, [-16, 16]],
    'niveaux égaux, égalité' => [1200, 1200, 0.5, [0, 0]],
    'le favori gagne : attendu 0,76 → 32 × 0,24 = 7,69' => [1400, 1200, 1.0, [8, -8]],
    'le favori perd : 32 × −0,76 = −24,31' => [1400, 1200, 0.0, [-24, 24]],
    'l\'outsider gagne : 32 × 0,76 = 24,31' => [1200, 1400, 1.0, [24, -24]],
    'égalité contre plus fort : 32 × (0,5 − 0,24) = 8,31' => [1200, 1400, 0.5, [8, -8]],
]);
