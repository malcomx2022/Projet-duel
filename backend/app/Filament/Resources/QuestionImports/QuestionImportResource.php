<?php

namespace App\Filament\Resources\QuestionImports;

use App\Filament\Resources\QuestionImports\Pages\ManageQuestionImports;
use App\Filament\Resources\Questions\QuestionResource;
use App\Models\QuestionImport;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Module « Import en lot » de demo/admin/index.html. Les droits sont dans QuestionImportPolicy.
 * Écarts avec la démo : le formulaire s'ouvre par un bouton et porte aussi la difficulté ; chaque import garde
 * sa ligne et son rapport, qui se relisent plus tard (la démo n'affichait le rapport qu'une fois).
 */
class QuestionImportResource extends Resource
{
    protected static ?string $model = QuestionImport::class;

    protected static ?string $slug = 'question-imports';

    // Après Signalements : l'ordre de la démo (Questions, Import en lot, …) demanderait de renuméroter les autres modules.
    protected static ?int $navigationSort = 2; // Questions, Import en lot, Traductions, Saisons, Tournois, Signalements : l'ordre de la démo

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.imports.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.imports.import');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.imports.label');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('admin.imports.date'))
                    ->dateTime('d/m/Y H:i', 'Africa/Porto-Novo'),
                TextColumn::make('author.name')
                    ->label(__('admin.imports.author'))
                    ->placeholder(__('admin.none')),
                TextColumn::make('theme')
                    ->label(__('admin.questions.theme'))
                    ->formatStateUsing(fn (string $state): string => __("admin.themes.{$state}"))
                    // Sans thème : un fichier Excel, dont chaque ligne porte les siens.
                    ->placeholder(__('admin.imports.per_row')),
                TextColumn::make('event')
                    ->label(__('admin.questions.event'))
                    ->formatStateUsing(fn (string $state): string => __("admin.events.{$state}"))
                    ->placeholder(fn (QuestionImport $record): string => $record->theme === null ? __('admin.imports.per_row') : __('admin.events.permanent')),
                TextColumn::make('difficulty')
                    ->label(__('admin.questions.difficulty_short'))
                    ->placeholder(__('admin.imports.per_row')),
                TextColumn::make('lines_total')
                    ->label(__('admin.imports.lines'))
                    ->alignEnd(),
                TextColumn::make('created_count')
                    ->label(__('admin.imports.created'))
                    ->alignEnd(),
                TextColumn::make('rejected_count')
                    ->label(__('admin.imports.rejected'))
                    ->alignEnd()
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),
            ])
            ->recordActions([
                Action::make('report')
                    ->label(__('admin.imports.report'))
                    ->visible(fn (QuestionImport $record): bool => $record->rejected_count > 0)
                    ->modalHeading(fn (QuestionImport $record): string => self::summary($record))
                    ->schema(fn (QuestionImport $record): array => [
                        TextEntry::make('errors')
                            ->hiddenLabel()
                            ->state(collect($record->errors)->map(fn (array $error): string => __('admin.imports.error_line', [
                                'line' => $error['line'], 'reason' => $error['reason'], 'text' => $error['text'],
                            ]))->all())
                            ->listWithLineBreaks(),
                    ])
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('admin.imports.close')),
                Action::make('drafts')
                    ->label(__('admin.imports.drafts'))
                    ->visible(fn (QuestionImport $record): bool => $record->created_count > 0 && auth('admin')->user()->role->allows('questions'))
                    ->url(fn (QuestionImport $record): string => QuestionResource::getUrl('index', ['filters' => ['import_id' => ['value' => $record->id]]])),
            ]);
    }

    /** La phrase de la démo : « 2 question(s) importée(s) en brouillon, 1 rejetée(s). » */
    public static function summary(QuestionImport $import): string
    {
        return __('admin.imports.summary', ['created' => $import->created_count, 'rejected' => $import->rejected_count]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageQuestionImports::route('/'),
        ];
    }
}
