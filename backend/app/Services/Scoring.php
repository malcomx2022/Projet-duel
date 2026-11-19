<?php

namespace App\Services;

/** Calculs du duel, sans base ni horloge : chaque règle se vérifie à la main. */
final class Scoring
{
    /**
     * Points d'une réponse : la base pour une bonne réponse, plus un bonus de rapidité proportionnel
     * au temps restant, arrondi à l'entier inférieur. Aucun bonus sous $minMs (réponse trop rapide pour
     * être honnête) ni à partir de $limitMs.
     */
    public static function points(bool $correct, int $elapsedMs, int $base, int $bonusMax, int $limitMs, int $minMs): int
    {
        if (! $correct) {
            return 0;
        }

        if ($elapsedMs < $minMs || $elapsedMs >= $limitMs) {
            return $base;
        }

        return $base + intdiv($bonusMax * ($limitMs - $elapsedMs), $limitMs);
    }

    /**
     * Variation de niveau Elo des deux joueurs. $resultA : 1 victoire de A, 0.5 égalité, 0 défaite.
     *
     * @return array{0: int, 1: int} Variation de A, variation de B (toujours opposées)
     */
    public static function elo(int $eloA, int $eloB, float $resultA, int $k): array
    {
        $expectedA = 1 / (1 + 10 ** (($eloB - $eloA) / 400));
        $delta = (int) round($k * ($resultA - $expectedA));

        return [$delta, -$delta];
    }
}
