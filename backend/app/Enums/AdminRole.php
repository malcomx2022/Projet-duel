<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AdminRole: string implements HasLabel
{
    case Admin = 'admin';
    case Validator = 'validator';
    case Sales = 'sales';
    case Support = 'support';

    /**
     * Modules ouverts à chaque rôle (docs/contexte-projet.md et docs/plans/lot-3.md, « Droits par rôle »).
     * L'administrateur ouvre tout, y compris ce qui n'est pas listé ici : Équipe, Journal, Réglages.
     */
    private const MODULES = [
        'validator' => ['dashboard', 'questions', 'reports', 'imports', 'translations'],
        'sales' => [
            'dashboard', 'seasons', 'sponsors', 'rewards', 'trails', 'payments',
            // Lot 8 (docs/plans/lot-8.md, « Droits par rôle »). « reports » désigne déjà les Signalements.
            'merchants', 'coupons', 'tournaments', 'notifications', 'sponsor_reports',
        ],
        'support' => ['dashboard', 'reports', 'players', 'duels', 'payments'],
    ];

    public function allows(string $module): bool
    {
        return $this === self::Admin || in_array($module, self::MODULES[$this->value], true);
    }

    public function getLabel(): string
    {
        return __("admin.roles.{$this->value}");
    }
}
