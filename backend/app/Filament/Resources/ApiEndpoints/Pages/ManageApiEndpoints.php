<?php

namespace App\Filament\Resources\ApiEndpoints\Pages;

use App\Filament\Resources\ApiEndpoints\ApiEndpointResource;
use Filament\Resources\Pages\ManageRecords;

class ManageApiEndpoints extends ManageRecords
{
    protected static string $resource = ApiEndpointResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.endpoints.description');
    }
}
