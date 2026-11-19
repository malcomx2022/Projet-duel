<?php

namespace App\Filament\Resources\QuestionReports\Pages;

use App\Filament\Resources\QuestionReports\QuestionReportResource;
use Filament\Resources\Pages\ManageRecords;

class ManageQuestionReports extends ManageRecords
{
    protected static string $resource = QuestionReportResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.reports.description');
    }

    protected function getHeaderActions(): array
    {
        return []; // un signalement vient du jeu, jamais de l'administration
    }
}
