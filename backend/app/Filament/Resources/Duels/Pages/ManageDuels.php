<?php

namespace App\Filament\Resources\Duels\Pages;

use App\Filament\Resources\Duels\DuelResource;
use Filament\Resources\Pages\ManageRecords;

class ManageDuels extends ManageRecords
{
    protected static string $resource = DuelResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.duels.description');
    }

    protected function getHeaderActions(): array
    {
        return []; // lecture seule : un duel naît dans le jeu
    }
}
