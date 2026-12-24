<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\ManageIntegrations;
use App\Filament\Pages\ManageTranslations;
use App\Filament\Resources\ApiKeys\ApiKeyResource;
use App\Filament\Resources\Duels\DuelResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\QuestionReports\QuestionReportResource;
use App\Filament\Resources\Questions\QuestionResource;
use App\Filament\Resources\Rewards\RewardResource;
use App\Filament\Resources\Seasons\SeasonResource;
use App\Filament\Resources\Sponsors\SponsorResource;
use App\Filament\Resources\Tournaments\TournamentResource;
use App\Filament\Resources\Webhooks\WebhookResource;
use App\Services\Dashboard;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Liste « À traiter » : un compteur par module que le rôle peut ouvrir, avec le lien vers le module. */
class TodoStats extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $pollingInterval = null;

    private const RESOURCES = [
        'questions' => QuestionResource::class,
        'reports' => QuestionReportResource::class,
        'duels' => DuelResource::class,
        'rewards' => RewardResource::class,
        'sponsors' => SponsorResource::class,
        'api_keys' => ApiKeyResource::class,
        'webhooks' => WebhookResource::class,
        'translations' => ManageTranslations::class,
        'integrations' => ManageIntegrations::class,
        'payments' => PaymentResource::class,
        'refunds' => PaymentResource::class,
        'seasons' => SeasonResource::class,
        'tournaments' => TournamentResource::class,
    ];

    protected function getHeading(): ?string
    {
        return __('admin.dashboard.todo');
    }

    protected function getStats(): array
    {
        $stats = [];

        foreach (app(Dashboard::class)->todo(auth('admin')->user()->role) as $module => $count) {
            $stats[] = Stat::make(__("admin.dashboard.todo_items.{$module}"), $count)
                ->color($count > 0 ? 'warning' : 'gray')
                // « À rembourser » ouvre la liste déjà filtrée : ces lignes se perdraient parmi les paiements réussis.
                ->url($module === 'refunds'
                    ? PaymentResource::getUrl('index', ['filters' => ['undelivered' => ['isActive' => true]]])
                    : self::RESOURCES[$module]::getUrl());
        }

        return $stats;
    }
}
