<?php

namespace App\Filament\Resources\Questions;

use App\Filament\Resources\Questions\Pages\ManageQuestions;
use App\Models\Question;
use App\Models\QuestionImport;
use App\Services\QuestionWorkflow;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Module « Questions » de demo/admin/index.html. Les droits sont dans QuestionPolicy, les statuts dans QuestionWorkflow.
 * Écarts avec la démo : quatre champs de réponse au lieu d'un champ à points-virgules (une réponse peut en contenir un),
 * et l'anglais demande aussi ses quatre réponses (la table question_translations les exige).
 */
class QuestionResource extends Resource
{
    protected static ?string $model = Question::class;

    protected static ?string $slug = 'questions';

    protected static ?int $navigationSort = 1; // Questions, Import en lot, Traductions, Saisons, Tournois, Signalements : l'ordre de la démo

    private const STATUSES = ['draft', 'pending', 'published', 'retired'];

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.questions.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.questions.question');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.questions.label');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['fr', 'en']);
    }

    /** Libellé d'un événement ; « Permanent » sans événement. Un code inconnu (venu d'un import) s'affiche tel quel. */
    public static function eventLabel(?string $event): string
    {
        $event ??= 'permanent';

        return trans()->has("admin.events.{$event}") ? __("admin.events.{$event}") : $event;
    }

    /**
     * Valeurs du formulaire pour une question existante.
     *
     * @return array<string, mixed>
     */
    public static function formData(Question $question): array
    {
        $text = fn (string $locale): array => [
            'prompt' => $question->{$locale}?->prompt,
            'answers' => $question->{$locale}?->answers ?? [null, null, null, null],
            'explanation' => $question->{$locale}?->explanation,
        ];

        return [
            'fr' => $text('fr'),
            'en' => $text('en'),
            'correct_number' => $question->correct_index + 1,
            'theme' => $question->theme,
            'event' => $question->event,
            'difficulty' => $question->difficulty,
            'valid_from' => $question->valid_from?->toDateString(),
            'valid_until' => $question->valid_until?->toDateString(),
            'source' => $question->source,
        ];
    }

    /**
     * Règle d'une réponse : différente des trois autres, sans compter la casse ni les espaces, comme les deux imports.
     * $answers est le chemin des quatre réponses vu du champ : « fr.answers » ici, « answers » dans Traductions.
     */
    public static function distinctAnswer(string $answers, int $index): Closure
    {
        return fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $answers, $index): void {
            $normalize = fn (mixed $answer): string => mb_strtolower(trim((string) $answer));

            if (filled($value) && in_array($normalize($value), array_map($normalize, Arr::except((array) $get($answers), $index)), true)) {
                $fail(__('admin.questions.duplicate_answer'));
            }
        };
    }

    public static function form(Schema $schema): Schema
    {
        $answers = fn (string $locale): array => array_map(function (int $index) use ($locale) {
            $field = TextInput::make("{$locale}.answers.{$index}")
                ->label(__('admin.questions.answer', ['number' => $index + 1]))
                ->maxLength(120)
                ->rule(static::distinctAnswer("{$locale}.answers", $index));

            // En anglais, les réponses ne sont exigées que si l'énoncé est saisi.
            return $locale === 'fr' ? $field->required() : $field->requiredWith('en.prompt');
        }, range(0, 3));

        return $schema
            ->columns(2)
            ->components([
                Textarea::make('fr.prompt')
                    ->label(__('admin.questions.prompt_fr'))
                    ->required()
                    ->maxLength(300)
                    ->columnSpanFull(),
                ...$answers('fr'),
                Select::make('correct_number')
                    ->label(__('admin.questions.correct_number'))
                    ->options([1 => '1', 2 => '2', 3 => '3', 4 => '4'])
                    ->required(),
                Textarea::make('fr.explanation')
                    ->label(__('admin.questions.explanation'))
                    ->maxLength(500)
                    ->columnSpanFull(),
                Select::make('theme')
                    ->label(__('admin.questions.theme'))
                    ->options(collect(config('duel.themes'))->mapWithKeys(fn (string $theme) => [$theme => __("admin.themes.{$theme}")])->all())
                    ->required(),
                Select::make('event')
                    ->label(__('admin.questions.event'))
                    ->options(collect(config('duel.events'))->mapWithKeys(fn (string $event) => [$event => __("admin.events.{$event}")])->all())
                    ->placeholder(__('admin.events.permanent')),
                Select::make('difficulty')
                    ->label(__('admin.questions.difficulty'))
                    ->options([1 => '1', 2 => '2', 3 => '3'])
                    ->required(), // après l'événement, comme la démo
                // Revue fonctionnelle du 12 décembre : le tirage filtrait déjà sur ces dates, que rien ne permettait de saisir.
                DatePicker::make('valid_from')
                    ->label(__('admin.questions.valid_from'))
                    ->helperText(__('admin.questions.valid_help')),
                DatePicker::make('valid_until')
                    ->label(__('admin.questions.valid_until'))
                    ->afterOrEqual('valid_from'),
                TextInput::make('source')
                    ->label(__('admin.questions.source'))
                    ->helperText(__('admin.questions.source_help'))
                    ->maxLength(500)
                    ->columnSpanFull(),
                Section::make(__('admin.questions.english'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('en.prompt')
                            ->label(__('admin.questions.prompt_en'))
                            ->maxLength(300)
                            ->columnSpanFull(),
                        ...$answers('en'),
                        Textarea::make('en.explanation')
                            ->label(__('admin.questions.explanation'))
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        // Une action de changement de statut : visible si la politique l'accorde, et un refus métier s'affiche en clair.
        $step = fn (string $name, string $color, bool $confirm, Closure $do) => Action::make($name)
            ->label(__("admin.questions.actions.{$name}"))
            ->color($color)
            ->visible(fn (Question $record): bool => auth('admin')->user()->can($name, $record))
            ->requiresConfirmation($confirm)
            ->action(function (Question $record) use ($name, $do): void {
                try {
                    $do(app(QuestionWorkflow::class), $record);
                } catch (DomainException $refusal) {
                    Notification::make()->title($refusal->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title(__("admin.questions.done.{$name}"))->success()->send();
            });

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('fr.prompt')
                    ->label(__('admin.questions.prompt'))
                    ->weight(FontWeight::Bold)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('theme')
                    ->label(__('admin.questions.theme'))
                    ->formatStateUsing(fn (string $state): string => __("admin.themes.{$state}")),
                TextColumn::make('event')
                    ->label(__('admin.questions.event'))
                    ->state(fn (Question $record): string => self::eventLabel($record->event)),
                TextColumn::make('difficulty')
                    ->label(__('admin.questions.difficulty_short')),
                TextColumn::make('success_rate')
                    ->label(__('admin.questions.rate'))
                    ->state(fn (Question $record): ?int => $record->successRate())
                    ->formatStateUsing(fn (int $state): string => "{$state} %")
                    // Comme la démo : « Pas encore jouée ». Jouée, mais trop peu pour un taux qui dise quelque chose : un tiret.
                    ->placeholder(fn (Question $record): string => $record->plays_count === 0 ? __('admin.questions.never_played') : __('admin.none'))
                    ->color(fn (Question $record): ?string => $record->toRetire() ? 'danger' : null)
                    ->description(fn (Question $record): ?string => $record->toRetire() ? __('admin.questions.to_retire') : null),
                IconColumn::make('has_english')
                    ->label(__('admin.questions.english_short'))
                    ->state(fn (Question $record): bool => $record->en !== null)
                    ->boolean(),
                TextColumn::make('status')
                    ->label(__('admin.questions.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.questions.statuses.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'published' => 'success',
                        'pending' => 'warning',
                        'retired' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.questions.status'))
                    ->options(collect(self::STATUSES)->mapWithKeys(fn (string $status) => [$status => __("admin.questions.statuses.{$status}")])->all()),
                // Lot 8 : « Voir les brouillons » d'un import en lot arrive ici, filtré sur cet import.
                SelectFilter::make('import_id')
                    ->label(__('admin.imports.label'))
                    ->options(fn (): array => QuestionImport::latest('id')->limit(50)->get()
                        ->mapWithKeys(fn (QuestionImport $import) => [$import->id => __('admin.imports.option', ['id' => $import->id, 'date' => $import->created_at->format('d/m/Y')])])->all()),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (Question $record): bool => auth('admin')->user()->can('update', $record))
                    ->mutateRecordDataUsing(fn (Question $record): array => self::formData($record))
                    ->using(fn (Question $record, array $data): Question => app(QuestionWorkflow::class)->save($record, $data, auth('admin')->user())),
                $step('submit', 'primary', false, fn (QuestionWorkflow $workflow, Question $question) => $workflow->submit($question))
                    ->label(fn (Question $record): string => __('admin.questions.actions.'.($record->status === 'retired' ? 'resubmit' : 'submit'))),
                $step('validate', 'success', true, fn (QuestionWorkflow $workflow, Question $question) => $workflow->publish($question, auth('admin')->user()))
                    ->modalDescription(__('admin.questions.validate_confirm')),
                $step('reject', 'gray', false, fn (QuestionWorkflow $workflow, Question $question) => $workflow->reject($question)),
                $step('retire', 'danger', true, fn (QuestionWorkflow $workflow, Question $question) => $workflow->retire($question))
                    ->modalDescription(__('admin.questions.retire_confirm')),
            ])
            // Revue fonctionnelle du 12 décembre : les brouillons d'un import se soumettaient un par un.
            ->toolbarActions([
                BulkAction::make('submit_selected')
                    ->label(__('admin.questions.actions.submit_selected'))
                    ->visible(fn (): bool => auth('admin')->user()->role->allows('questions'))
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records): void {
                        $done = 0;
                        foreach ($records as $question) {
                            try {
                                // Même contrôle que le bouton de la ligne ; sans source, la question reste en brouillon.
                                if (auth('admin')->user()->can('submit', $question)) {
                                    app(QuestionWorkflow::class)->submit($question);
                                    $done++;
                                }
                            } catch (DomainException) {
                            }
                        }

                        Notification::make()->title(__('admin.questions.done.submit_selected', ['done' => $done, 'skipped' => $records->count() - $done]))
                            ->color($done === $records->count() ? 'success' : 'warning')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageQuestions::route('/'),
        ];
    }
}
