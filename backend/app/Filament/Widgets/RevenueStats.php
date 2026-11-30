<?php

namespace App\Filament\Widgets;

use App\Services\Dashboard;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * « Revenus de la saison », pour les rôles qui ouvrent le module Sponsors. Une seule source avant le lot 5 :
 * les sponsors encaissés. Parcours, commerçants et achats dans le jeu s'ajouteront avec les paiements.
 */
class RevenueStats extends StatsOverviewWidget
{
    protected static ?int $sort = 3;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return auth('admin')->user()?->role->allows('sponsors') ?? false;
    }

    protected function getHeading(): ?string
    {
        return __('admin.dashboard.revenue');
    }

    protected function getStats(): array
    {
        $revenue = app(Dashboard::class)->revenue();

        return [
            Stat::make(__('admin.dashboard.sponsors_paid'), __('admin.fcfa', ['amount' => number_format($revenue['sponsors'], 0, ',', ' ')]))
                ->description($revenue['season'] ?? __('admin.dashboard.no_season')),
            Stat::make(__('admin.dashboard.payments_paid'), __('admin.fcfa', ['amount' => number_format($revenue['payments'], 0, ',', ' ')]))
                ->description($revenue['season'] ?? __('admin.dashboard.no_season')),
            Stat::make(__('admin.dashboard.merchants_active'), __('admin.fcfa', ['amount' => number_format($revenue['merchants'], 0, ',', ' ')])),
        ];
    }
}
