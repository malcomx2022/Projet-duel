<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Questions\QuestionResource;
use App\Models\Question;
use App\Models\QuestionTranslation;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/**
 * Module « Traductions » de demo/admin/index.html : couverture par langue des questions publiées ou à valider, et
 * liste de celles qui n'ont pas d'anglais, avec « Ajouter la traduction ». Ouvert au valideur et à l'administrateur.
 * La traduction se saisit ici même pour une question publiée (que le module Questions ne modifie pas) : elle ne touche
 * ni la réponse juste ni la source, et le membre qui la saisit est noté comme relecteur (reviewed_by).
 */
class ManageTranslations extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'translations';

    protected static ?int $navigationSort = 3; // Questions, Import en lot, Traductions, Saisons, Tournois, Signalements : l'ordre de la démo

    private const ACTIVE = ['pending', 'published'];

    public static function canAccess(): bool
    {
        return (bool) auth('admin')->user()?->role->allows('translations');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.translations.label');
    }

    public function getTitle(): string
    {
        return __('admin.translations.label');
    }

    public function getSubheading(): ?string
    {
        return __('admin.translations.description');
    }

    public function content(Schema $schema): Schema
    {
        $active = Question::whereIn('status', self::ACTIVE)->count();
        $english = Question::whereIn('status', self::ACTIVE)->whereHas('en')->count();
        $percent = $active ? (int) round(100 * $english / $active) : 0; // comme la démo : 0 % sans question

        return $schema->components([
            Grid::make(2)->schema([
                Section::make(__('admin.translations.locales.fr'))
                    ->description(__('admin.translations.coverage_fr', ['count' => $active])),
                Section::make(__('admin.translations.locales.en'))
                    // En rouge sous 80 %, en vert au-delà, comme la démo.
                    ->description(new HtmlString('<span style="color: var(--'.($percent < 80 ? 'danger' : 'success').'-600)">'
                        .e(__('admin.translations.coverage_en', ['percent' => $percent, 'done' => $english, 'missing' => $active - $english])).'</span>')),
            ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Question::query()->with('fr')->whereIn('status', self::ACTIVE)->whereDoesntHave('en'))
            ->defaultSort('id')
            ->emptyStateHeading(__('admin.translations.all_done'))
            ->columns([
                TextColumn::make('fr.prompt')
                    ->label(__('admin.translations.question'))
                    ->weight(FontWeight::SemiBold)
                    ->wrap(),
                TextColumn::make('theme')
                    ->label(__('admin.questions.theme'))
                    ->formatStateUsing(fn (string $state): string => __("admin.themes.{$state}")),
                TextColumn::make('status')
                    ->label(__('admin.questions.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.questions.statuses.{$state}"))
                    ->color(fn (string $state): string => $state === 'published' ? 'success' : 'warning'),
            ])
            ->recordActions([
                Action::make('translate')
                    ->label(__('admin.translations.add'))
                    ->button()
                    ->modalHeading(__('admin.translations.add'))
                    ->modalDescription(fn (Question $record): string => $record->fr?->prompt ?? '')
                    ->schema(fn (Question $record): array => [
                        Textarea::make('prompt')->label(__('admin.translations.prompt'))->required()->maxLength(300),
                        // La réponse française en aide : l'ordre des quatre réponses est le même dans chaque langue.
                        ...array_map(fn (int $index) => TextInput::make("answers.{$index}")
                            ->label(__('admin.questions.answer', ['number' => $index + 1]))
                            ->helperText($record->fr?->answers[$index] ?? null)
                            ->required()
                            ->maxLength(120)
                            ->rule(QuestionResource::distinctAnswer('answers', $index)), range(0, 3)),
                        Textarea::make('explanation')->label(__('admin.questions.explanation'))->maxLength(500),
                    ])
                    ->action(function (Question $record, array $data): void {
                        abort_unless(static::canAccess(), 403);
                        abort_unless(in_array($record->status, self::ACTIVE, true) && ! $record->en()->exists(), 409);

                        // Le journal d'audit est écrit par le trait Auditable du modèle.
                        (new QuestionTranslation([
                            'question_id' => $record->id,
                            'locale' => 'en',
                            'prompt' => $data['prompt'],
                            'answers' => array_values($data['answers']),
                            'explanation' => $data['explanation'] ?? null,
                        ]))->forceFill(['reviewed_by' => auth('admin')->id()])->save();

                        // Une question À valider est encore relue : celui qui l'a traduite ne la valide pas (règle 4).
                        if ($record->status === 'pending') {
                            $record->forceFill(['last_edited_by' => auth('admin')->id()])->save();
                        }

                        Notification::make()->title(__('admin.translations.saved'))->success()->send();
                    }),
            ]);
    }
}
