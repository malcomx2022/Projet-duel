<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/**
 * Module « Tableau de bord » de demo/admin/index.html, ouvert aux quatre rôles : chaque widget décide
 * de ce que le rôle voit (app/Filament/Widgets). Les chiffres viennent de App\Services\Dashboard.
 */
class Dashboard extends BaseDashboard
{
    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.steering');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.dashboard.label');
    }

    public function getTitle(): string
    {
        return __('admin.dashboard.label');
    }
}
