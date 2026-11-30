<?php

namespace App\Filament\Resources\QuestionImports\Pages;

use App\Filament\Resources\QuestionImports\QuestionImportResource;
use App\Models\QuestionImport;
use App\Services\QuestionBatchImporter;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageQuestionImports extends ManageRecords
{
    protected static string $resource = QuestionImportResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.imports.description');
    }

    protected function getHeaderActions(): array
    {
        $options = fn (string $list, string $labels) => collect(config("duel.{$list}"))->mapWithKeys(fn (string $code) => [$code => __("admin.{$labels}.{$code}")])->all();

        return [
            Action::make('import')
                ->label(__('admin.imports.submit'))
                ->modalHeading(__('admin.imports.label'))
                ->modalSubmitActionLabel(__('admin.imports.submit'))
                ->visible(fn (): bool => auth('admin')->user()->can('create', QuestionImport::class))
                ->schema([
                    Textarea::make('lines')
                        ->label(__('admin.imports.lines_field'))
                        ->helperText(__('admin.imports.format'))
                        ->rows(8)
                        ->required()
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (count(QuestionBatchImporter::lines((string) $value)) > QuestionBatchImporter::MAX_LINES) {
                                $fail(__('admin.imports.too_many', ['max' => QuestionBatchImporter::MAX_LINES]));
                            }
                        }),
                    Select::make('theme')
                        ->label(__('admin.questions.theme'))
                        ->options($options('themes', 'themes'))
                        ->required(),
                    Select::make('event')
                        ->label(__('admin.questions.event'))
                        ->options($options('events', 'events'))
                        ->placeholder(__('admin.events.permanent')),
                    // Absente de la démo, qui mettait 2 partout : une difficulté fausse fausse le tirage des duels.
                    Select::make('difficulty')
                        ->label(__('admin.questions.difficulty'))
                        ->options([1 => 1, 2 => 2, 3 => 3])
                        ->default(2)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $import = app(QuestionBatchImporter::class)->import(
                        $data['lines'], $data['theme'], $data['event'] ?? null, (int) $data['difficulty'], auth('admin')->user(),
                    );

                    Notification::make()
                        ->title(QuestionImportResource::summary($import))
                        ->body($import->rejected_count > 0 ? __('admin.imports.see_report') : null)
                        ->color($import->rejected_count > 0 ? 'warning' : 'success')
                        ->send();
                }),
        ];
    }
}
