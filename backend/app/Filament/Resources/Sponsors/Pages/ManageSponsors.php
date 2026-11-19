<?php

namespace App\Filament\Resources\Sponsors\Pages;

use App\Filament\Resources\Sponsors\SponsorResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSponsors extends ManageRecords
{
    protected static string $resource = SponsorResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.sponsors.description');
    }

    protected function getHeaderActions(): array
    {
        return [
            // Un sponsor naît au statut Prospect, en XOF (valeurs par défaut de la base).
            CreateAction::make()
                ->label(__('admin.sponsors.new'))
                ->modalHeading(__('admin.sponsors.new')),
        ];
    }
}
