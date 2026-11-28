<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Filament\Resources\Payments\PaymentResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePayments extends ManageRecords
{
    protected static string $resource = PaymentResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.payments.description');
    }

    protected function getHeaderActions(): array
    {
        return []; // lecture seule : un paiement naît dans le jeu
    }
}
