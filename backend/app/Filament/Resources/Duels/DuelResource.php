<?php

namespace App\Filament\Resources\Duels;

use App\Filament\Resources\Duels\Pages\ManageDuels;
use App\Models\CheatFlag;
use App\Models\Duel;
use App\Services\AntiCheat;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Module « Duels et anti-triche » de demo/admin/index.html : les duels clos, en lecture seule, et les deux
 * décisions sur un duel suspect. L'accès suit AdminRole::allows('duels') ; le droit de décider est DuelPolicy::review.
 */
class DuelResource extends Resource
{
    protected static ?string $model = Duel::class;

    protected static ?string $slug = 'duels';

    protected static ?int $navigationSort = 2; // Joueurs puis Duels, comme la démo

    // Sans cela, Filament titre la page « Duels Et Anti-triche ».
    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.community');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.duels.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.duels.label');
    }

    // DuelPolicy sert d'abord aux joueurs (play) : l'accès de l'équipe au module se décide ici.
    public static function canViewAny(): bool
    {
        return auth('admin')->user()?->role->allows('duels') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereIn('state', ['finished', 'cancelled'])
            // Une recherche abandonnée passe aussi « cancelled », sans avoir été jouée : seule une date de fin dit un duel joué.
            ->whereNotNull('finished_at')
            ->with(['playerA', 'playerB', 'flags']);
    }

    /** Statut affiché : Annulé, Suspect (une alerte attend une décision) ou Terminé. */
    public static function status(Duel $duel): string
    {
        return match (true) {
            $duel->state === 'cancelled' => 'cancelled',
            $duel->flags->contains('decision', 'pending') => 'suspect',
            default => 'finished',
        };
    }

    public static function table(Table $table): Table
    {
        $decide = fn (string $name, callable $do) => Action::make($name)
            ->label(__("admin.duels.{$name}"))
            ->visible(fn (Duel $record): bool => auth('admin')->user()->can('review', $record))
            ->requiresConfirmation()
            ->action(function (Duel $record) use ($name, $do): void {
                try {
                    $do(app(AntiCheat::class), $record);
                } catch (DomainException $refusal) {
                    Notification::make()->title($refusal->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title(__("admin.duels.{$name}_done"))->success()->send();
            });

        $pending = fn (Builder $flags) => $flags->where('decision', 'pending');

        return $table
            ->defaultSort('finished_at', 'desc')
            ->columns([
                TextColumn::make('finished_at')
                    ->label(__('admin.duels.date'))
                    ->dateTime('d/m/Y H:i', config('duel.timezone'))
                    ->sortable(),
                TextColumn::make('playerA.nickname')
                    ->label(__('admin.duels.player_a'))
                    ->searchable(),
                TextColumn::make('playerB.nickname')
                    ->label(__('admin.duels.player_b'))
                    ->placeholder(__('admin.none'))
                    ->searchable(),
                TextColumn::make('mode')
                    ->label(__('admin.duels.mode'))
                    ->formatStateUsing(fn (string $state): string => trans()->has("admin.duels.modes.{$state}") ? __("admin.duels.modes.{$state}") : $state),
                TextColumn::make('score')
                    ->label(__('admin.duels.score'))
                    ->state(fn (Duel $record): string => $record->player_b_id === null ? (string) $record->score_a : "{$record->score_a} – {$record->score_b}"),
                TextColumn::make('alert')
                    ->label(__('admin.duels.alert'))
                    ->state(fn (Duel $record): string => $record->flags
                        ->map(fn (CheatFlag $flag): string => __("admin.duels.rules.{$flag->rule}", $flag->detail ?? []))
                        ->implode(' · '))
                    ->wrap(),
                TextColumn::make('status')
                    ->label(__('admin.duels.status'))
                    ->state(fn (Duel $record): string => self::status($record))
                    ->formatStateUsing(fn (string $state): string => __("admin.duels.statuses.{$state}"))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'suspect' => 'danger',
                        default => 'gray', // terminé ou annulé : couleurs de la démo (ST)
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.duels.status'))
                    ->options(collect(['suspect', 'finished', 'cancelled'])->mapWithKeys(fn (string $status) => [$status => __("admin.duels.statuses.{$status}")])->all())
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'suspect' => $query->where('state', 'finished')->whereHas('flags', $pending),
                        'finished' => $query->where('state', 'finished')->whereDoesntHave('flags', $pending),
                        'cancelled' => $query->where('state', 'cancelled'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                $decide('cancel', fn (AntiCheat $antiCheat, Duel $duel) => $antiCheat->cancel($duel))
                    ->color('danger')
                    ->modalDescription(__('admin.duels.cancel_confirm')),
                $decide('clear', fn (AntiCheat $antiCheat, Duel $duel) => $antiCheat->clear($duel))
                    ->color('gray'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDuels::route('/'),
        ];
    }
}
