<?php

namespace App\Filament\Resources\ApiKeys;

use App\Filament\Resources\ApiKeys\Pages\ManageApiKeys;
use App\Models\ApiKey;
use App\Models\Sponsor;
use App\Services\ApiKeys;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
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

/**
 * Module « Clés d'API » de demo/admin/index.html. Les droits sont dans ApiKeyPolicy (rôle admin seul).
 * Écarts avec la démo : la portée se coche parmi les quatre portées de l'API, au lieu de
 * « Lecture seule / Lecture et écriture » ; le client « Application du jeu » n'existe pas (le jeu passe
 * par le jeton du joueur) ; une clé ne se supprime pas, elle se révoque.
 */
class ApiKeyResource extends Resource
{
    protected static ?string $model = ApiKey::class;

    protected static ?string $slug = 'api-keys';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = -4; // Clés, Points d'accès, Webhooks, Intégrations, Journal des appels, État du système, Équipe et rôles, Réglages : l'ordre de la démo

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.technical');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.api_keys.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.api_keys.key');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.api_keys.label');
    }

    /** La clé complète, montrée une fois : elle n'est stockée nulle part, la page suivante ne la connaît plus. */
    public static function reveal(string $title, string $plain): void
    {
        Notification::make()->title($title)->body(__('admin.api_keys.shown_once', ['key' => $plain]))->success()->persistent()->send();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('admin.api_keys.name_field'))
                    ->required()
                    ->maxLength(150),
                Select::make('client')
                    ->label(__('admin.api_keys.client'))
                    ->options(collect(ApiKey::CLIENTS)->mapWithKeys(fn (string $client) => [$client => __("admin.api_keys.clients.{$client}")])->all())
                    ->default('partner')
                    ->required(),
                CheckboxList::make('scopes')
                    ->label(__('admin.api_keys.scopes'))
                    ->options(collect(ApiKey::SCOPES)->mapWithKeys(fn (string $scope) => [
                        $scope => $scope.' · '.__('admin.api_keys.scope_labels.'.str_replace(':', '_', $scope)),
                    ])->all()),
                // Une clé liée à un sponsor ne lit que le bilan de ce sponsor ; sans sponsor, elle n'en lit aucun.
                Select::make('sponsor_id')
                    ->label(__('admin.api_keys.sponsor'))
                    ->options(fn (): array => Sponsor::orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->helperText(__('admin.api_keys.sponsor_help')),
                // Au moins 1 : à zéro, le compteur de l'intergiciel ne bloquerait rien.
                TextInput::make('quota_per_minute')
                    ->label(__('admin.api_keys.quota_field'))
                    ->integer()
                    ->minValue(1)
                    ->maxValue(6000)
                    ->default(60)
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        $can = fn (ApiKey $record): bool => auth('admin')->user()->can('update', $record);

        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.api_keys.name'))
                    ->weight(FontWeight::Bold)
                    ->searchable(),
                TextColumn::make('client')
                    ->label(__('admin.api_keys.client'))
                    ->formatStateUsing(fn (string $state): string => __("admin.api_keys.clients.{$state}")),
                TextColumn::make('scopes')
                    ->label(__('admin.api_keys.scopes'))
                    ->badge()
                    ->color('gray')
                    ->placeholder(__('admin.none')),
                TextColumn::make('quota_per_minute')
                    ->label(__('admin.api_keys.quota'))
                    ->alignEnd(),
                TextColumn::make('prefix')
                    ->label(__('admin.api_keys.prefix'))
                    ->fontFamily('mono'),
                TextColumn::make('last_used_at')
                    ->label(__('admin.api_keys.last_used'))
                    ->since()
                    ->placeholder(__('admin.api_keys.never')),
                TextColumn::make('status')
                    ->label(__('admin.api_keys.status'))
                    ->state(fn (ApiKey $record): string => $record->isRevoked() ? 'revoked' : 'active')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.api_keys.statuses.{$state}"))
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'danger'), // Révoquée en rouge, comme la démo
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.api_keys.status'))
                    ->options(['active' => __('admin.api_keys.statuses.active'), 'revoked' => __('admin.api_keys.statuses.revoked')])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'active' => $query->whereNull('revoked_at'),
                        'revoked' => $query->whereNotNull('revoked_at'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('regenerate')
                    ->label(__('admin.api_keys.regenerate'))
                    ->visible($can)
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.api_keys.regenerate_confirm'))
                    ->action(fn (ApiKey $record) => self::reveal(__('admin.api_keys.regenerated'), app(ApiKeys::class)->regenerate($record))),
                Action::make('revoke')
                    ->label(__('admin.api_keys.revoke'))
                    ->color('danger')
                    ->visible($can)
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.api_keys.revoke_confirm'))
                    ->action(function (ApiKey $record): void {
                        app(ApiKeys::class)->revoke($record);

                        Notification::make()->title(__('admin.api_keys.revoked'))->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageApiKeys::route('/'),
        ];
    }
}
