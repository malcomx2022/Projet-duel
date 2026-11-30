<?php

namespace App\Filament\Resources\Merchants\Pages;

use App\Filament\Resources\Merchants\MerchantResource;
use App\Models\Merchant;
use App\Services\Merchants;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageMerchants extends ManageRecords
{
    protected static string $resource = MerchantResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.merchants.description');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('admin.merchants.new'))
                ->modalHeading(__('admin.merchants.new'))
                // En attente, au prix de sa formule, avec son jeton de QR : c'est le service qui les pose.
                ->using(fn (array $data): Merchant => app(Merchants::class)->create($data)),
        ];
    }
}
