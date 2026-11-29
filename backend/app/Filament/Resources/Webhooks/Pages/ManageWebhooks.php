<?php

namespace App\Filament\Resources\Webhooks\Pages;

use App\Filament\Resources\Webhooks\WebhookResource;
use App\Models\Webhook;
use App\Services\Webhooks;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageWebhooks extends ManageRecords
{
    protected static string $resource = WebhookResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.webhooks.description');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('admin.webhooks.new'))
                ->modalHeading(__('admin.webhooks.new'))
                // Créé par l'équipe : activé d'emblée. Le secret de signature ne se montre qu'ici.
                ->using(function (array $data): Webhook {
                    [$webhook, $secret] = app(Webhooks::class)->register(null, $data['url'], $data['events']);

                    Notification::make()->title(__('admin.webhooks.created'))
                        ->body(__('admin.webhooks.secret_shown', ['secret' => $secret]))->success()->persistent()->send();

                    return $webhook;
                })
                ->successNotification(null),
        ];
    }
}
