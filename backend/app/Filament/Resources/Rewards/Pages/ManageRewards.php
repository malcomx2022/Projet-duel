<?php

namespace App\Filament\Resources\Rewards\Pages;

use App\Filament\Resources\Rewards\RewardResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageRewards extends ManageRecords
{
    protected static string $resource = RewardResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.rewards.description');
    }

    protected function getHeaderActions(): array
    {
        return [
            // Un lot naît au statut « À attribuer » (valeur par défaut de la base).
            CreateAction::make()
                ->label(__('admin.rewards.new'))
                ->modalHeading(__('admin.rewards.new')),
        ];
    }
}
