<?php

namespace App\Filament\Resources\Tournaments\Pages;

use App\Filament\Resources\Tournaments\TournamentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTournaments extends ManageRecords
{
    protected static string $resource = TournamentResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.tournaments.description');
    }

    protected function getHeaderActions(): array
    {
        return [
            // Un tournoi naît « Programmé » (valeur par défaut de la base) : la tâche planifiée l'ouvrira à l'heure dite.
            CreateAction::make()
                ->label(__('admin.tournaments.new'))
                ->modalHeading(__('admin.tournaments.new'))
                ->mutateDataUsing(fn (array $data): array => $data + ['country' => config('duel.country')]),
        ];
    }
}
