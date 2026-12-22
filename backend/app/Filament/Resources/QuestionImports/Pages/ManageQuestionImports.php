<?php

namespace App\Filament\Resources\QuestionImports\Pages;

use App\Filament\Resources\QuestionImports\QuestionImportResource;
use App\Models\QuestionImport;
use App\Services\QuestionBatchImporter;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Validation\ValidationException;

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
            // Le canevas Excel, sans passer par la commande questions:import du serveur (demande du 22 décembre).
            Action::make('import_file')
                ->label(__('admin.imports.file_submit'))
                ->modalHeading(__('admin.imports.file_submit'))
                ->modalSubmitActionLabel(__('admin.imports.submit'))
                ->visible(fn (): bool => auth('admin')->user()->can('create', QuestionImport::class))
                ->schema([
                    FileUpload::make('file')
                        ->label(__('admin.imports.file_field'))
                        ->helperText(__('admin.imports.file_help', ['max' => QuestionBatchImporter::MAX_FILE_ROWS]))
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->maxSize(2048)
                        // Lu puis oublié : le fichier n'est pas gardé sur le serveur.
                        ->storeFiles(false)
                        ->required(),
                ])
                ->action(function (array $data, Action $action): void {
                    try {
                        $import = app(QuestionBatchImporter::class)->importFile(
                            $data['file']->getRealPath(), $data['file']->getClientOriginalName(), auth('admin')->user(),
                        );
                    } catch (ValidationException $e) {
                        Notification::make()->title($e->validator->errors()->first())->danger()->send();
                        $action->halt();
                    }

                    $this->notifyImported($import);
                }),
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

                    $this->notifyImported($import);
                }),
        ];
    }

    private function notifyImported(QuestionImport $import): void
    {
        Notification::make()
            ->title(QuestionImportResource::summary($import))
            ->body($import->rejected_count > 0 ? __('admin.imports.see_report') : null)
            ->color($import->rejected_count > 0 ? 'warning' : 'success')
            ->send();
    }
}
