<?php

namespace App\Filament\Resources\Rewards;

use App\Filament\Resources\Rewards\Pages\ManageRewards;
use App\Models\Reward;
use App\Services\Audit;
use App\Services\Rewards;
use App\Services\Tournaments;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Module « Lots » de demo/admin/index.html. Les droits sont dans RewardPolicy, la règle d'attribution dans Rewards.
 * Écart avec la démo : la saison et le sponsor se choisissent dans les listes enregistrées, au lieu de textes libres.
 * Sans sponsor, le lot est « offert par Duel Bénin », comme dans la démo.
 */
class RewardResource extends Resource
{
    protected static ?string $model = Reward::class;

    protected static ?string $slug = 'rewards';

    protected static ?string $recordTitleAttribute = 'label';

    protected static ?int $navigationSort = 4; // Sponsors, Commerçants, Coupons, Lots, Parcours, Paiements : l'ordre de la démo

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.revenue');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.rewards.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.rewards.reward');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.rewards.label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('label')
                    ->label(__('admin.rewards.reward_column'))
                    ->required()
                    ->maxLength(150)
                    ->columnSpanFull(),
                Select::make('season_id')
                    ->label(__('admin.rewards.season'))
                    ->relationship('season', 'name')
                    ->required(),
                Select::make('sponsor_id')
                    ->label(__('admin.rewards.sponsor'))
                    ->relationship('sponsor', 'name')
                    ->placeholder(__('admin.rewards.house')),
                // Lot d'un tournoi (lot 8) : il s'attribue alors d'après le classement du tournoi, pas celui de la saison.
                // Aucun tournoi doté avant l'avis juridique (décision du 30 novembre) : le champ n'apparaît qu'avec l'interrupteur de Réglages.
                Select::make('tournament_id')
                    ->label(__('admin.rewards.tournament'))
                    ->relationship('tournament', 'name')
                    ->placeholder(__('admin.none'))
                    ->visible(fn (): bool => app(Tournaments::class)->endowedAllowed()),
                TextInput::make('condition')
                    ->label(__('admin.rewards.condition_field'))
                    ->maxLength(150)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('label')
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('label')
                    ->label(__('admin.rewards.reward_column'))
                    ->weight(FontWeight::Bold)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('season.name')
                    ->label(__('admin.rewards.season')),
                TextColumn::make('sponsor.name')
                    ->label(__('admin.rewards.sponsor'))
                    ->placeholder(__('admin.rewards.house')),
                TextColumn::make('condition')
                    ->label(__('admin.rewards.condition')),
                TextColumn::make('winner.nickname')
                    ->label(__('admin.rewards.winner'))
                    ->placeholder(__('admin.none')),
                TextColumn::make('status')
                    ->label(__('admin.rewards.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.rewards.statuses.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'delivered' => 'success',
                        'assigned' => 'info', // couleurs de la démo (ST)
                        default => 'warning', // à attribuer
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.rewards.status'))
                    ->options(collect(['to_assign', 'assigned', 'delivered'])->mapWithKeys(fn (string $status) => [$status => __("admin.rewards.statuses.{$status}")])->all()),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (Reward $record): bool => auth('admin')->user()->can('update', $record)),
                Action::make('assign')
                    ->label(__('admin.rewards.assign'))
                    ->visible(fn (Reward $record): bool => auth('admin')->user()->can('assign', $record))
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.rewards.assign_confirm'))
                    ->action(function (Reward $record): void {
                        try {
                            $winner = app(Rewards::class)->assignToFirst($record);
                        } catch (DomainException $refusal) {
                            Notification::make()->title($refusal->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title(__('admin.rewards.assign_done', ['nickname' => $winner->nickname]))->success()->send();
                    }),
                // Revue fonctionnelle du 12 décembre : sans numéro, personne ne pouvait joindre le gagnant pour lui remettre son lot.
                // Le numéro n'apparaît qu'à la demande, et chaque consultation est écrite au journal.
                Action::make('contact')
                    ->label(__('admin.rewards.contact'))
                    ->color('gray')
                    ->visible(fn (Reward $record): bool => auth('admin')->user()->can('deliver', $record) && $record->winner !== null && ! $record->winner->trashed())
                    ->mountUsing(function (Reward $record): void {
                        Audit::record('reward.contact_viewed', $record, null, ['label' => $record->label, 'winner_id' => $record->winner_id]);
                    })
                    ->modalHeading(__('admin.rewards.contact'))
                    ->modalDescription(fn (Reward $record): string => __('admin.rewards.contact_body', [
                        'nickname' => $record->winner->nickname,
                        'phone' => $record->winner->phone_verified_at ? $record->winner->phone : __('admin.rewards.no_phone'),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('admin.close')),
                Action::make('deliver')
                    ->label(__('admin.rewards.deliver'))
                    ->color('success')
                    // Gagnant qui a supprimé son compte : plus de remise possible, seulement « Retirer l'attribution ».
                    ->visible(fn (Reward $record): bool => auth('admin')->user()->can('deliver', $record) && ! $record->winner?->trashed())
                    ->requiresConfirmation()
                    ->action(fn (Reward $record) => self::attempt(fn () => app(Rewards::class)->deliver($record), 'deliver_done')),
                Action::make('unassign')
                    ->label(__('admin.rewards.unassign'))
                    ->color('danger')
                    ->visible(fn (Reward $record): bool => auth('admin')->user()->can('unassign', $record))
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.rewards.unassign_confirm'))
                    ->action(fn (Reward $record) => self::attempt(fn () => app(Rewards::class)->unassign($record), 'unassign_done')),
            ]);
    }

    /** Lance l'action ; un refus métier (statut changé entre-temps) s'affiche en clair. */
    private static function attempt(callable $do, string $done): void
    {
        try {
            $do();
        } catch (DomainException $refusal) {
            Notification::make()->title($refusal->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title(__("admin.rewards.{$done}"))->success()->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageRewards::route('/'),
        ];
    }
}
