<?php

namespace App\Filament\Resources\Webhooks;

use App\Filament\Resources\Webhooks\Pages\ManageWebhooks;
use App\Models\Webhook;
use App\Rules\PublicHttpsUrl;
use App\Services\Webhooks;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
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
 * Module « Webhooks » de demo/admin/index.html. Les droits sont dans WebhookPolicy (rôle admin seul).
 * Écarts avec la démo : les événements se cochent parmi les huit du projet, au lieu d'un texte libre ;
 * le secret de signature se montre une fois à la création ; « Réussite » se compte sur les envois gardés (90 jours).
 */
class WebhookResource extends Resource
{
    protected static ?string $model = Webhook::class;

    protected static ?string $slug = 'webhooks';

    protected static ?string $recordTitleAttribute = 'url';

    protected static ?int $navigationSort = -2; // Clés, Points d'accès, Webhooks, Intégrations, Journal des appels, État du système, Équipe et rôles, Réglages : l'ordre de la démo

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.technical');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.webhooks.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.webhooks.webhook');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.webhooks.label');
    }

    public static function getEloquentQuery(): Builder
    {
        // Le « ping » du bouton « Tester » n'est pas un événement du jeu : il ne compte pas dans « Réussite ».
        return parent::getEloquentQuery()->with('apiKey')->withCount([
            'deliveries' => fn (Builder $query) => $query->where('event', '!=', 'ping'),
            'deliveries as delivered_count' => fn (Builder $query) => $query->where('event', '!=', 'ping')->whereNotNull('delivered_at'),
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Même règle que pour un partenaire : https, et un hôte qui ne mène qu'à des adresses publiques.
                TextInput::make('url')
                    ->label(__('admin.webhooks.url_field'))
                    ->required()
                    ->maxLength(2000)
                    ->rule(new PublicHttpsUrl),
                CheckboxList::make('events')
                    ->label(__('admin.webhooks.events'))
                    ->options(array_combine(Webhook::EVENTS, Webhook::EVENTS))
                    ->columns(2)
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        $can = fn (Webhook $record): bool => auth('admin')->user()->can('update', $record);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('url')
                    ->label(__('admin.webhooks.url'))
                    ->weight(FontWeight::Bold)
                    ->searchable(),
                TextColumn::make('events')
                    ->label(__('admin.webhooks.events'))
                    ->state(fn (Webhook $record): string => implode(', ', $record->events)),
                TextColumn::make('last_delivery_at')
                    ->label(__('admin.webhooks.last'))
                    ->since()
                    ->placeholder(__('admin.webhooks.never')),
                TextColumn::make('success')
                    ->label(__('admin.webhooks.success'))
                    ->state(fn (Webhook $record): ?string => $record->deliveries_count
                        ? round(100 * $record->delivered_count / $record->deliveries_count).' %'
                        : null)
                    ->placeholder(__('admin.none')),
                TextColumn::make('enabled')
                    ->label(__('admin.webhooks.state'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => __('admin.endpoints.states.'.($state ? 'on' : 'off')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    // Pourquoi il est désactivé : c'est ce que l'administrateur doit décider.
                    ->description(fn (Webhook $record): ?string => match (true) {
                        $record->enabled => null,
                        $record->disabled_reason === 'failures' => __('admin.webhooks.auto_disabled'),
                        $record->disabled_reason === 'key_revoked' => __('admin.webhooks.key_revoked'),
                        $record->disabled_reason === 'manual' => null,
                        $record->api_key_id !== null => __('admin.webhooks.to_review', ['key' => $record->apiKey?->name]),
                        default => null,
                    }),
            ])
            ->filters([
                SelectFilter::make('enabled')
                    ->label(__('admin.webhooks.state'))
                    ->options([1 => __('admin.endpoints.states.on'), 0 => __('admin.endpoints.states.off')]),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('test')
                    ->label(__('admin.webhooks.test'))
                    ->visible($can)
                    ->action(function (Webhook $record): void {
                        if (! $record->enabled) {
                            Notification::make()->title(__('admin.webhooks.test_disabled'))->danger()->send();

                            return;
                        }

                        $status = app(Webhooks::class)->test($record);

                        match (true) {
                            $status === null => Notification::make()->title(__('admin.webhooks.test_no_answer'))->danger()->send(),
                            $status >= 200 && $status < 300 => Notification::make()->title(__('admin.webhooks.test_ok', ['status' => $status]))->success()->send(),
                            default => Notification::make()->title(__('admin.webhooks.test_failed', ['status' => $status]))->danger()->send(),
                        };
                    }),
                Action::make('toggle')
                    ->label(fn (Webhook $record): string => __('admin.webhooks.'.($record->enabled ? 'disable' : 'enable')))
                    ->color(fn (Webhook $record): string => $record->enabled ? 'danger' : 'success')
                    // Un webhook dont la clé est révoquée ne se réactive pas : le partenaire est parti (revue des écrans).
                    ->visible(fn (Webhook $record): bool => $can($record) && ($record->enabled || $record->apiKey?->revoked_at === null))
                    ->requiresConfirmation()
                    ->action(function (Webhook $record): void {
                        if (! $record->enabled && $record->apiKey?->revoked_at !== null) {
                            Notification::make()->title(__('admin.webhooks.key_revoked'))->danger()->send();

                            return;
                        }

                        // Réactivé, il repart de zéro : sinon un seul échec le recouperait aussitôt.
                        $record->forceFill($record->enabled
                            ? ['enabled' => false, 'disabled_reason' => 'manual']
                            : ['enabled' => true, 'consecutive_failures' => 0, 'disabled_reason' => null])->save();

                        Notification::make()->title(__('admin.webhooks.'.($record->enabled ? 'enabled' : 'disabled')))->success()->send();
                    }),
                Action::make('rotate')
                    ->label(__('admin.webhooks.rotate'))
                    ->color('gray')
                    ->visible($can)
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.webhooks.rotate_confirm'))
                    ->action(function (Webhook $record): void {
                        $secret = app(Webhooks::class)->rotateSecret($record);

                        Notification::make()->title(__('admin.webhooks.rotated'))
                            ->body(__('admin.webhooks.secret_shown', ['secret' => $secret]))->success()->persistent()->send();
                    }),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageWebhooks::route('/'),
        ];
    }
}
