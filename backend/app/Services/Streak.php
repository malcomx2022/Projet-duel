<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Série de jours consécutifs, sans base ni horloge. Seul le défi du jour la fait avancer.
 * Les jours sont des dates de Cotonou au format AAAA-MM-JJ.
 *
 * Un jour manqué se rattrape par un joker, une fois par semaine civile (du lundi au dimanche).
 * Deux jours manqués de suite, ou un jour manqué sans joker : la série repart à 1.
 */
final class Streak
{
    /**
     * La série après le défi du jour $day.
     *
     * @return array{0: int, 1: ?string} La nouvelle série, et le jour du dernier joker utilisé
     */
    public static function after(?string $lastPlayedOn, int $streak, ?string $jokerUsedOn, string $day, int $jokersPerWeek): array
    {
        return match (self::gap($lastPlayedOn, $day)) {
            0 => [$streak, $jokerUsedOn],          // déjà compté aujourd'hui
            1 => [$streak + 1, $jokerUsedOn],      // joué hier
            2 => self::jokerAvailable($jokerUsedOn, $day, $jokersPerWeek) ? [$streak + 1, $day] : [1, $jokerUsedOn],
            default => [1, $jokerUsedOn],          // premier défi, ou plus d'un jour manqué
        };
    }

    /** La série à afficher le jour $day, avant d'avoir joué : zéro dès qu'elle ne peut plus être sauvée. */
    public static function current(?string $lastPlayedOn, int $streak, ?string $jokerUsedOn, string $day, int $jokersPerWeek): int
    {
        return match (self::gap($lastPlayedOn, $day)) {
            0, 1 => $streak,
            2 => self::jokerAvailable($jokerUsedOn, $day, $jokersPerWeek) ? $streak : 0,
            default => 0,
        };
    }

    public static function jokerAvailable(?string $jokerUsedOn, string $day, int $jokersPerWeek): bool
    {
        return $jokersPerWeek >= 1
            && ($jokerUsedOn === null || ! CarbonImmutable::parse($jokerUsedOn)->isSameWeek(CarbonImmutable::parse($day)));
    }

    /** Nombre de jours entre le dernier défi joué et $day ; nul si le joueur n'a jamais joué. */
    private static function gap(?string $lastPlayedOn, string $day): ?int
    {
        return $lastPlayedOn === null
            ? null
            : (int) CarbonImmutable::parse($lastPlayedOn)->diffInDays(CarbonImmutable::parse($day));
    }
}
