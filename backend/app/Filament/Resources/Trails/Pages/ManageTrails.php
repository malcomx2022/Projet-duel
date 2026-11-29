<?php

namespace App\Filament\Resources\Trails\Pages;

use App\Filament\Resources\Trails\TrailResource;
use App\Models\Trail;
use App\Services\TrailAdmin;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTrails extends ManageRecords
{
    protected static string $resource = TrailResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.trails.description');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('admin.trails.new'))
                ->modalHeading(__('admin.trails.new'))
                // Toujours au statut Brouillon : la publication est un geste à part, après la saisie des étapes.
                ->using(fn (array $data): Trail => app(TrailAdmin::class)->save(null, $data)),
        ];
    }
}
