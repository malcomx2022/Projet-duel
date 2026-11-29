<?php

namespace App\Filament\Resources\ApiEndpoints;

use App\Filament\Resources\ApiEndpoints\Pages\ManageApiEndpoints;
use App\Models\ApiEndpointSetting;
use App\Services\Endpoints;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Module « Points d'accès » de demo/admin/index.html. Les droits sont dans ApiEndpointSettingPolicy.
 * Les lignes viennent de la commande api:sync-endpoints ; l'intergiciel « endpoint » lit les réglages.
 * Écart avec la démo : une limite vide veut dire « pas de limite réglée », et GET /health ne se coupe pas.
 */
class ApiEndpointResource extends Resource
{
    protected static ?string $model = ApiEndpointSetting::class;

    protected static ?string $slug = 'api-endpoints';

    protected static ?string $recordTitleAttribute = 'path';

    protected static ?int $navigationSort = -3;

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.technical');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.endpoints.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.endpoints.endpoint');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.endpoints.label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('description')
                    ->label(__('admin.endpoints.role_field'))
                    ->maxLength(255),
                TextInput::make('limit_per_minute')
                    ->label(__('admin.endpoints.limit_field'))
                    ->integer()
                    ->minValue(1)
                    ->maxValue(100000),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('path')
            ->columns([
                TextColumn::make('method')
                    ->label(__('admin.endpoints.method')),
                TextColumn::make('path')
                    ->label(__('admin.endpoints.path'))
                    ->weight(FontWeight::Bold)
                    ->fontFamily('mono')
                    ->searchable(),
                TextColumn::make('description')
                    ->label(__('admin.endpoints.role'))
                    ->placeholder(__('admin.none')),
                TextColumn::make('auth')
                    ->label(__('admin.endpoints.auth'))
                    ->formatStateUsing(fn (string $state): string => __("admin.endpoints.auths.{$state}")),
                TextColumn::make('limit_per_minute')
                    ->label(__('admin.endpoints.limit'))
                    ->alignEnd()
                    ->placeholder(__('admin.none')),
                TextColumn::make('enabled')
                    ->label(__('admin.endpoints.state'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => __('admin.endpoints.states.'.($state ? 'on' : 'off')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('enabled')
                    ->label(__('admin.endpoints.state'))
                    ->options([1 => __('admin.endpoints.states.on'), 0 => __('admin.endpoints.states.off')]),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('toggle')
                    ->label(fn (ApiEndpointSetting $record): string => __('admin.endpoints.'.($record->enabled ? 'disable' : 'enable')))
                    ->color(fn (ApiEndpointSetting $record): string => $record->enabled ? 'danger' : 'success')
                    // GET /health ne se coupe jamais : son réglage n'est pas lu, le bouton mentirait.
                    ->visible(fn (ApiEndpointSetting $record): bool => auth('admin')->user()->can('update', $record)
                        && ! in_array("{$record->method} {$record->path}", Endpoints::ALWAYS_OPEN, true))
                    ->requiresConfirmation()
                    // La confirmation de paiement est la seule route signée par l'agrégateur : la couper se dit en clair.
                    ->modalDescription(fn (ApiEndpointSetting $record): ?string => match (true) {
                        ! $record->enabled => in_array("{$record->method} {$record->path}", Endpoints::CLOSED_BY_DEFAULT, true)
                            ? __('admin.endpoints.enable_closed_confirm')
                            : null,
                        $record->auth === 'signature' => __('admin.endpoints.disable_payment_confirm'),
                        default => __('admin.endpoints.disable_confirm'),
                    })
                    ->action(function (ApiEndpointSetting $record): void {
                        $record->update(['enabled' => ! $record->enabled]);

                        Notification::make()->title(__('admin.endpoints.'.($record->enabled ? 'enabled' : 'disabled')))->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageApiEndpoints::route('/'),
        ];
    }
}
