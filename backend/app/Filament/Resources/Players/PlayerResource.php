<?php

namespace App\Filament\Resources\Players;

use App\Filament\Resources\Players\Pages\ManagePlayers;
use App\Models\Player;
use App\Services\Players;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Module « Joueurs » de demo/admin/index.html. Les droits sont dans PlayerPolicy, les actions dans Players.
 * Écart avec la démo : la fiche est en lecture seule. La démo laisse modifier pseudo, ville et niveau ;
 * changer un niveau à la main fausserait un classement qui donne des lots (constat 1 du plan du lot 3).
 */
class PlayerResource extends Resource
{
    protected static ?string $model = Player::class;

    protected static ?string $slug = 'players';

    protected static ?int $navigationSort = 1; // Joueurs puis Duels, comme la démo

    protected static ?string $recordTitleAttribute = 'nickname';

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.community');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.players.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.players.player');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.players.label');
    }

    public static function getEloquentQuery(): Builder
    {
        // Duels joués : ceux que le joueur a lancés, et les duels directs où il était l'adversaire.
        // Rejouer la partie enregistrée d'un joueur ne lui compte pas un duel ; ni le défi du jour ni la partie
        // d'un tournoi n'en sont un (comme le tableau de bord).
        return parent::getEloquentQuery()->select('players.*')->selectSub(
            "select count(*) from duels where duels.state = 'finished' and duels.mode not in ('daily', 'tournament') and duels.deleted_at is null
                and (duels.player_a_id = players.id or (duels.mode = 'live' and duels.player_b_id = players.id))",
            'duels_count',
        );
    }

    /** Fiche du joueur, affichée en lecture seule par ViewAction. */
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('nickname')->label(__('admin.players.nickname')),
                TextInput::make('city')->label(__('admin.players.city')),
                TextInput::make('elo')->label(__('admin.players.elo')),
                TextInput::make('streak_days')->label(__('admin.players.streak')),
                TextInput::make('id')->label(__('admin.players.id'))->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        $act = fn (string $name, string $ability, callable $do) => Action::make($name)
            ->visible(fn (Player $record): bool => auth('admin')->user()->can($ability, $record))
            ->requiresConfirmation()
            ->action(function (Player $record) use ($name, $do): void {
                $do(app(Players::class), $record);

                Notification::make()->title(__("admin.players.done.{$name}"))->success()->send();
            });

        return $table
            ->recordTitleAttribute('nickname')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('nickname')
                    ->label(__('admin.players.nickname'))
                    ->weight(FontWeight::Bold)
                    ->description(fn (Player $record): ?string => $record->is_staff ? __('admin.players.staff') : null)
                    ->searchable(),
                TextColumn::make('city')
                    ->label(__('admin.players.city'))
                    ->searchable(),
                TextColumn::make('elo')
                    ->label(__('admin.players.elo'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('duels_count')
                    ->label(__('admin.players.duels'))
                    ->numeric(),
                IconColumn::make('phone_verified')
                    ->label(__('admin.players.phone_verified'))
                    ->state(fn (Player $record): bool => $record->phone_verified_at !== null)
                    ->boolean(),
                TextColumn::make('created_at')
                    ->label(__('admin.players.created_at'))
                    ->date('d/m/Y', config('duel.timezone'))
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('admin.players.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.statuses.{$state}"))
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'danger'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.players.status'))
                    ->options(['active' => __('admin.statuses.active'), 'suspended' => __('admin.statuses.suspended')]),
            ])
            ->recordActions([
                ViewAction::make(),
                $act('suspend', 'suspend', fn (Players $players, Player $player) => $players->suspend($player))
                    ->label(__('admin.players.suspend'))
                    ->color('danger')
                    ->modalDescription(__('admin.players.suspend_confirm')),
                $act('reactivate', 'reactivate', fn (Players $players, Player $player) => $players->reactivate($player))
                    ->label(__('admin.players.reactivate'))
                    ->color('success')
                    ->modalDescription(__('admin.players.reactivate_confirm')),
                $act('staff', 'markStaff', fn (Players $players, Player $player) => $players->setStaff($player, ! $player->is_staff))
                    ->label(fn (Player $record): string => __('admin.players.'.($record->is_staff ? 'unmark_staff' : 'mark_staff')))
                    ->color('gray')
                    ->modalDescription(__('admin.players.staff_confirm')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePlayers::route('/'),
        ];
    }
}
