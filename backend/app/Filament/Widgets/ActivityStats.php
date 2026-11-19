<?php

namespace App\Filament\Widgets;

use App\Services\Dashboard;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Les quatre chiffres d'activité du tableau de bord, vus par tous les rôles.
 * Écart avec la démo : « Défis envoyés par WhatsApp » ne se mesure pas (le partage se fait dans le téléphone
 * du joueur) ; le quatrième chiffre compte les défis par lien effectivement relevés.
 */
class ActivityStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    // Les chiffres sont en cache cinq minutes : les redemander toutes les cinq secondes ne servirait à rien.
    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $activity = app(Dashboard::class)->activity();
        $number = fn (int $value): string => number_format($value, 0, ',', ' ');

        return [
            Stat::make(__('admin.dashboard.active_players'), $number($activity['active_players'])),
            Stat::make(__('admin.dashboard.duels_yesterday'), $number($activity['duels_yesterday'])),
            Stat::make(__('admin.dashboard.retention'), $activity['retention'] === null ? __('admin.none') : "{$activity['retention']} %"),
            Stat::make(__('admin.dashboard.challenges'), $number($activity['challenges'])),
        ];
    }
}
