<?php

namespace App\Filament\Resources\Questions\Pages;

use App\Filament\Resources\Questions\QuestionResource;
use App\Models\Question;
use App\Services\QuestionWorkflow;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageQuestions extends ManageRecords
{
    protected static string $resource = QuestionResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.questions.description');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('admin.questions.new'))
                ->modalHeading(__('admin.questions.new'))
                // Toujours au statut Brouillon, au nom du membre connecté.
                ->using(fn (array $data): Question => app(QuestionWorkflow::class)->save(null, $data, auth('admin')->user())),
        ];
    }
}
