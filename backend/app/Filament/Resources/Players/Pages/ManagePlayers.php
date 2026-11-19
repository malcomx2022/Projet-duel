<?php

namespace App\Filament\Resources\Players\Pages;

use App\Filament\Resources\Players\PlayerResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePlayers extends ManageRecords
{
    protected static string $resource = PlayerResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.players.description');
    }

    protected function getHeaderActions(): array
    {
        return []; // un joueur se crée dans le jeu, jamais dans l'administration
    }
}
