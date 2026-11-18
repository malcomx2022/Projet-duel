<?php

namespace App\Filament\Resources\AdminUsers\Pages;

use App\Enums\AdminStatus;
use App\Filament\Resources\AdminUsers\AdminUserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Str;

class ManageAdminUsers extends ManageRecords
{
    protected static string $resource = AdminUserResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.team.description');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('admin.team.invite'))
                ->modalHeading(__('admin.team.invite'))
                // Un invité n'entre pas : statut Invité et mot de passe aléatoire que personne ne connaît,
                // remplacé par un mot de passe provisoire à l'activation.
                ->mutateDataUsing(fn (array $data): array => [
                    ...$data,
                    'status' => AdminStatus::Invited,
                    'password' => Str::password(32),
                ]),
        ];
    }
}
