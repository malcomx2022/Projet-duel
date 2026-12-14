<?php

namespace App\Filament\Resources\Seasons;

use App\Filament\Resources\Questions\QuestionResource;
use App\Filament\Resources\Seasons\Pages\ManageSeasons;
use App\Models\Season;
use App\Services\Seasons;
use App\Services\SponsorReports;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Module « Saisons » de demo/admin/index.html. Les droits sont dans SeasonPolicy, les statuts dans Seasons.
 * Écarts avec la démo : l'événement se choisit dans la liste de config/duel.php (c'est son code qui relie
 * la saison à ses questions), et le sponsor principal dans les sponsors enregistrés, au lieu de deux textes libres.
 */
class SeasonResource extends Resource
{
    protected static ?string $model = Season::class;

    protected static ?string $slug = 'seasons';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 4; // Questions, Import en lot, Traductions, Saisons, Tournois, Signalements : l'ordre de la démo

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.seasons.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.seasons.season');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.seasons.label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('admin.seasons.name'))
                    ->required()
                    ->maxLength(100),
                DatePicker::make('starts_on')
                    ->label(__('admin.seasons.starts_on'))
                    ->required(),
                DatePicker::make('ends_on')
                    ->label(__('admin.seasons.ends_on'))
                    ->required()
                    ->after('starts_on')
                    // Deux saisons ne se chevauchent pas : un jour de jeu appartient à une seule saison.
                    ->rules([fn (Get $get, ?Season $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                        if ($get('starts_on') && $value && app(Seasons::class)->overlaps($get('starts_on'), $value, $record?->id)) {
                            $fail(__('admin.seasons.overlap'));
                        }
                    }]),
                Select::make('event') // Nom, Début, Fin, Événement : l'ordre de la démo
                    ->label(__('admin.seasons.event_field'))
                    ->options(collect(config('duel.events'))->mapWithKeys(fn (string $event) => [$event => __("admin.events.{$event}")])->all())
                    ->placeholder(__('admin.seasons.no_event')),
                // Signé ou payé seulement : un prospect n'a ni emplacement dans le jeu ni bilan.
                Select::make('sponsor_id')
                    ->label(__('admin.seasons.sponsor'))
                    ->relationship('sponsor', 'name', fn (Builder $query) => $query->whereIn('status', SponsorReports::STATUSES))
                    ->placeholder(__('admin.none')),
            ]);
    }

    public static function table(Table $table): Table
    {
        // Une action de changement de statut : visible si la politique l'accorde, et un refus métier s'affiche en clair.
        $step = fn (string $name, Closure $do) => Action::make($name)
            ->label(__("admin.seasons.actions.{$name}"))
            ->visible(fn (Season $record): bool => auth('admin')->user()->can($name, $record))
            ->requiresConfirmation()
            ->action(function (Season $record, array $data) use ($name, $do): void {
                try {
                    $result = $do(app(Seasons::class), $record);
                } catch (DomainException $refusal) {
                    Notification::make()->title($refusal->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title(trans_choice("admin.seasons.done.{$name}", (int) $result, ['count' => (int) $result]))->success()->send();
            });

        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('starts_on')
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.seasons.season_column'))
                    ->weight(FontWeight::Bold)
                    ->searchable(),
                TextColumn::make('starts_on')
                    ->label(__('admin.seasons.starts_on'))
                    ->date('d/m/Y'),
                TextColumn::make('ends_on')
                    ->label(__('admin.seasons.ends_on'))
                    ->date('d/m/Y'),
                TextColumn::make('event')
                    ->label(__('admin.seasons.event'))
                    ->state(fn (Season $record): string => $record->event ? QuestionResource::eventLabel($record->event) : __('admin.seasons.no_event')),
                TextColumn::make('sponsor.name')
                    ->label(__('admin.seasons.sponsor'))
                    ->placeholder(__('admin.none')),
                TextColumn::make('status')
                    ->label(__('admin.seasons.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.seasons.statuses.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'scheduled' => 'info', // couleurs de la démo (ST)
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.seasons.status'))
                    ->options(collect(['draft', 'scheduled', 'active', 'closed'])->mapWithKeys(fn (string $status) => [$status => __("admin.seasons.statuses.{$status}")])->all()),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (Season $record): bool => auth('admin')->user()->can('update', $record)),
                $step('schedule', fn (Seasons $seasons, Season $season) => $seasons->schedule($season))
                    ->modalDescription(__('admin.seasons.schedule_confirm')),
                $step('activate', fn (Seasons $seasons, Season $season) => $seasons->activate($season))
                    ->color('success')
                    ->modalDescription(__('admin.seasons.activate_confirm')),
                // Clore ne se défait pas : le membre voit le nombre de joueurs touchés et retape le nom de la saison.
                $step('close', fn (Seasons $seasons, Season $season) => $seasons->close($season))
                    ->color('danger')
                    ->modalDescription(fn (): string => trans_choice('admin.seasons.close_confirm', $count = app(Seasons::class)->rankedCount(), ['count' => $count, 'elo' => Seasons::BASE_ELO]))
                    ->schema([
                        TextInput::make('confirmation')
                            ->label(__('admin.seasons.close_type'))
                            ->required()
                            ->in(fn (Season $record): array => [$record->name])
                            ->validationMessages(['in' => __('admin.seasons.close_mismatch')]),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSeasons::route('/'),
        ];
    }
}
