<?php

namespace App\Filament\Resources\ApiKeys\Pages;

use App\Filament\Resources\ApiKeys\ApiKeyResource;
use App\Models\ApiKey;
use App\Services\ApiKeys;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageApiKeys extends ManageRecords
{
    protected static string $resource = ApiKeyResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.api_keys.description');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('admin.api_keys.new'))
                ->modalHeading(__('admin.api_keys.new'))
                // La création passe par le service : c'est lui qui tire la clé et n'en garde que l'empreinte.
                ->using(function (array $data): ApiKey {
                    [$key, $plain] = app(ApiKeys::class)->create($data);
                    ApiKeyResource::reveal(__('admin.api_keys.created'), $plain);

                    return $key;
                })
                ->successNotification(null),
        ];
    }
}
