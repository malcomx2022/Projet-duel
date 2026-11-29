<?php

namespace App\Filament\Resources\ApiRequestLogs\Pages;

use App\Filament\Resources\ApiRequestLogs\ApiRequestLogResource;
use Filament\Resources\Pages\ManageRecords;

class ManageApiRequestLogs extends ManageRecords
{
    protected static string $resource = ApiRequestLogResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.api_log.description');
    }
}
