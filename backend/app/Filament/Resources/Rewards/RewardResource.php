<?php

namespace App\Filament\Resources\Rewards;

use App\Filament\Resources\Rewards\Pages\ManageRewards;
use App\Models\Reward;
use App\Services\Rewards;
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
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(__('admin.rewards.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.rewards.statuses.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'delivered' => 'success',
                        'assigned' => 'warning',
                        default => 'gray',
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
                    ->modalDescription(fn (Reward $record): string => __('admin.rewards.assign_confirm.'.($record->season?->status === 'closed' ? 'frozen' : 'live')))
                    ->action(function (Reward $record): void {
                        try {
                            $winner = app(Rewards::class)->assignToFirst($record);
                        } catch (DomainException $refusal) {
                            Notification::make()->title($refusal->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title(__('admin.rewards.assign_done', ['nickname' => $winner->nickname]))->success()->send();
                    }),
                Action::make('deliver')
                    ->label(__('admin.rewards.deliver'))
                    ->color('success')
                    ->visible(fn (Reward $record): bool => auth('admin')->user()->can('deliver', $record))
                    ->requiresConfirmation()
                    ->action(function (Reward $record): void {
                        app(Rewards::class)->deliver($record);

                        Notification::make()->title(__('admin.rewards.deliver_done'))->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageRewards::route('/'),
        ];
    }
}
