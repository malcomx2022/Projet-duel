<?php

namespace App\Filament\Resources\Tournaments;

use App\Filament\Resources\Tournaments\Pages\ManageTournaments;
use App\Models\Tournament;
use App\Services\Tournaments;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * Module « Tournois » de demo/admin/index.html. Les droits sont dans TournamentPolicy, les statuts dans Tournaments.
 * Écarts avec la démo : le tournoi a une heure de début et de fin, et s'ouvre et se clôt seul (tournaments:tick) ;
 * « Lancer » et « Clore » restent, en secours, pour l'administrateur ; le sponsor se choisit dans les sponsors
 * enregistrés ; le lot n'est pas un texte libre : c'est un lot du module Lots rattaché au tournoi.
 */
class TournamentResource extends Resource
{
    protected static ?string $model = Tournament::class;

    protected static ?string $slug = 'tournaments';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 5; // Questions, Import en lot, Traductions, Saisons, Tournois, Signalements : l'ordre de la démo

    protected static bool $hasTitleCaseModelLabel = false;

    private const STATUSES = ['scheduled', 'live', 'finished'];

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.tournaments.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.tournaments.tournament');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.tournaments.label');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['sponsor', 'rewards'])->withCount('entries');
    }

    public static function form(Schema $schema): Schema
    {
        // Saisies et affichées à l'heure de Cotonou, gardées en UTC.
        $moment = fn (string $field) => DateTimePicker::make($field)
            ->label(__("admin.tournaments.{$field}"))
            ->timezone(config('duel.timezone'))
            ->seconds(false)
            ->required();

        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('admin.tournaments.name'))
                    ->required()
                    ->maxLength(100)
                    ->columnSpanFull(),
                Select::make('season_id')
                    ->label(__('admin.tournaments.season'))
                    ->relationship('season', 'name')
                    ->required(),
                Select::make('sponsor_id')
                    ->label(__('admin.tournaments.sponsor'))
                    ->relationship('sponsor', 'name')
                    ->placeholder(__('admin.none')),
                $moment('starts_at'),
                $moment('ends_at')->after('starts_at'),
            ]);
    }

    public static function table(Table $table): Table
    {
        // Un changement de statut : visible si la politique l'accorde, et un refus métier s'affiche en clair.
        $step = fn (string $name, Closure $do) => Action::make($name)
            ->label(__("admin.tournaments.actions.{$name}"))
            ->visible(fn (Tournament $record): bool => auth('admin')->user()->can($name, $record))
            ->requiresConfirmation()
            ->modalDescription(__("admin.tournaments.confirm.{$name}"))
            ->action(function (Tournament $record) use ($name, $do): void {
                abort_unless(auth('admin')->user()->can($name, $record), 403); // le bouton caché ne suffit pas

                try {
                    $do(app(Tournaments::class), $record);
                } catch (DomainException $refusal) {
                    Notification::make()->title($refusal->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title(__("admin.tournaments.done.{$name}"))->success()->send();
            });

        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.tournaments.tournament_column'))
                    ->weight(FontWeight::Bold)
                    ->searchable(),
                TextColumn::make('starts_at')
                    ->label(__('admin.tournaments.date'))
                    ->dateTime('d/m/Y H:i', config('duel.timezone')),
                TextColumn::make('sponsor.name')
                    ->label(__('admin.tournaments.sponsor'))
                    ->placeholder(__('admin.none')),
                TextColumn::make('entries_count')
                    ->label(__('admin.tournaments.entries'))
                    ->numeric() // « 8 420 », comme la démo
                    ->alignEnd(),
                TextColumn::make('prize')
                    ->label(__('admin.tournaments.prize'))
                    ->state(fn (Tournament $record): ?string => $record->rewards->pluck('label')->implode(' ; ') ?: null)
                    ->placeholder(__('admin.none')),
                TextColumn::make('status')
                    ->label(__('admin.tournaments.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.tournaments.statuses.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'live' => 'success',
                        'scheduled' => 'info', // couleurs de la démo (ST)
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.tournaments.status'))
                    ->options(collect(self::STATUSES)->mapWithKeys(fn (string $status) => [$status => __("admin.tournaments.statuses.{$status}")])->all()),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (Tournament $record): bool => auth('admin')->user()->can('update', $record)),
                $step('open', fn (Tournaments $tournaments, Tournament $tournament) => $tournaments->open($tournament))->color('success'),
                $step('close', fn (Tournaments $tournaments, Tournament $tournament) => $tournaments->close($tournament))->color('danger'),
                Action::make('ranking')
                    ->label(__('admin.tournaments.ranking'))
                    ->color('gray')
                    ->visible(fn (Tournament $record): bool => $record->status === 'finished')
                    ->modalHeading(fn (Tournament $record): string => __('admin.tournaments.ranking_heading', ['name' => $record->name]))
                    ->modalContent(fn (Tournament $record): HtmlString => new HtmlString('<ol>'.collect(app(Tournaments::class)->top($record, 20))
                        ->map(fn (array $row): string => '<li>'.e(__('admin.tournaments.ranking_line', $row)).'</li>')->implode('').'</ol>'))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('admin.merchants.close')),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTournaments::route('/'),
        ];
    }
}
