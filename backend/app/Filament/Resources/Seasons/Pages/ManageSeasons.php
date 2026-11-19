<?php

namespace App\Filament\Resources\Seasons\Pages;

use App\Filament\Resources\Seasons\SeasonResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSeasons extends ManageRecords
{
    protected static string $resource = SeasonResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.seasons.description');
    }

    protected function getHeaderActions(): array
    {
        return [
            // Une saison naît au statut Brouillon (valeur par défaut de la base).
            CreateAction::make()
                ->label(__('admin.seasons.new'))
                ->modalHeading(__('admin.seasons.new')),
        ];
    }
}
