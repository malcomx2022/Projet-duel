<?php

namespace App\Filament\Resources\NotificationCampaigns\Pages;

use App\Filament\Resources\NotificationCampaigns\NotificationCampaignResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageNotificationCampaigns extends ManageRecords
{
    protected static string $resource = NotificationCampaignResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.notifications.description');
    }

    protected function getHeaderActions(): array
    {
        return [
            // Une campagne naît « Brouillon » (valeur par défaut de la base), dans l'édition du jeu.
            CreateAction::make()
                ->label(__('admin.notifications.new'))
                ->modalHeading(__('admin.notifications.new'))
                ->mutateDataUsing(fn (array $data): array => $data + ['country' => config('duel.country'), 'created_by' => auth('admin')->id()]),
        ];
    }
}
