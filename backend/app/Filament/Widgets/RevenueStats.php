<?php

namespace App\Filament\Widgets;

use App\Services\Dashboard;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * « Revenus de la saison », pour les rôles qui ouvrent le module Sponsors : le total, puis les quatre sources
 * de la démo (sponsors encaissés, parcours vendus, commerçants actifs, achats dans le jeu).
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
        $fcfa = fn (int $amount): string => __('admin.fcfa', ['amount' => number_format($amount, 0, ',', ' ')]);

        return [
            Stat::make(__('admin.dashboard.revenue_total'), $fcfa($revenue['total']))
                ->description($revenue['season'] ?? __('admin.dashboard.no_season')),
            Stat::make(__('admin.dashboard.sponsors_paid'), $fcfa($revenue['sponsors'])),
            Stat::make(__('admin.dashboard.trails_sold'), $fcfa($revenue['trails'])),
            Stat::make(__('admin.dashboard.merchants_active'), $fcfa($revenue['merchants'])),
            Stat::make(__('admin.dashboard.game_purchases'), $fcfa($revenue['game'])),
        ];
    }
}
