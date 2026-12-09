<?php

namespace App\Filament\Resources\NotificationCampaigns;

use App\Filament\Resources\NotificationCampaigns\Pages\ManageNotificationCampaigns;
use App\Models\NotificationCampaign;
use App\Services\Notifications;
use App\Services\Settings;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Module « Notifications » de demo/admin/index.html. Les droits sont dans NotificationCampaignPolicy, l'envoi
 * dans App\Services\Notifications.
 * Écarts avec la démo : WhatsApp reste visible mais ne se choisit pas (hors du lot) ; la ville est un second
 * champ ; la campagne a une langue et une heure d'envoi ; la tâche planifiée envoie à l'heure dite ; une campagne envoyée ne se modifie ni ne se supprime.
 */
class NotificationCampaignResource extends Resource
{
    protected static ?string $model = NotificationCampaign::class;

    protected static ?string $slug = 'notifications';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?int $navigationSort = 4; // Joueurs, Duels, Ligues, Notifications : l'ordre de la démo

    protected static bool $hasTitleCaseModelLabel = false;

    private const STATUSES = ['draft', 'scheduled', 'sent'];

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.community');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.notifications.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.notifications.campaign');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.notifications.label');
    }

    public static function form(Schema $schema): Schema
    {
        $options = fn (array $keys, string $group): array => collect($keys)->mapWithKeys(fn (string $key) => [$key => __("admin.notifications.{$group}.{$key}")])->all();
        $cities = array_keys(config('duel.cities'));

        return $schema
            ->components([
                TextInput::make('title')
                    ->label(__('admin.notifications.title'))
                    ->required()
                    ->maxLength(100)
                    ->columnSpanFull(),
                // 80 caractères : le lien de désabonnement en prend près de 80 à la fin, et un SMS tient en 160.
                // La même limite vaut pour la notification push : un seul champ, et un téléphone coupe au-delà de deux lignes.
                Textarea::make('message')
                    ->label(__('admin.notifications.message'))
                    ->helperText(__('admin.notifications.message_help'))
                    ->required()
                    ->maxLength(80)
                    ->columnSpanFull(),
                Select::make('target')
                    ->label(__('admin.notifications.target'))
                    ->options($options(Notifications::TARGETS, 'targets'))
                    ->required()
                    ->live(),
                Select::make('target_city')
                    ->label(__('admin.notifications.target_city'))
                    ->options(array_combine($cities, $cities))
                    ->visible(fn (Get $get): bool => $get('target') === 'city')
                    ->required(),
                // Les trois canaux de la démo restent visibles ; seuls ceux qui s'envoient se choisissent.
                Select::make('channel')
                    ->label(__('admin.notifications.channel'))
                    ->options($options(Notifications::CHANNELS, 'channels'))
                    ->disableOptionWhen(fn (string $value): bool => ! in_array($value, Notifications::SENDABLE, true))
                    ->in(Notifications::SENDABLE)
                    ->helperText(__('admin.notifications.channel_help'))
                    ->default('sms')
                    ->required(),
                Select::make('locale')
                    ->label(__('admin.notifications.locale'))
                    ->options(fn (): array => collect(app(Settings::class)->get('locales', config('duel.locales')))
                        ->mapWithKeys(fn (string $locale) => [$locale => __("admin.settings.fields.{$locale}")])->all())
                    ->default('fr')
                    ->required(),
                // Saisie et affichée à l'heure de Cotonou, gardée en UTC.
                DateTimePicker::make('scheduled_at')
                    ->label(__('admin.notifications.scheduled_at'))
                    ->timezone(config('duel.timezone'))
                    ->seconds(false)
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        // Programmer ou envoyer : visible si la politique l'accorde ; la fenêtre dit combien de joueurs la campagne
        // joindrait à cet instant, et un refus métier (cible vide, déjà envoyée) s'affiche en clair.
        $step = fn (string $name, Closure $do) => Action::make($name)
            ->label(__("admin.notifications.actions.{$name}"))
            ->visible(fn (NotificationCampaign $record): bool => auth('admin')->user()->can($name, $record))
            ->requiresConfirmation()
            ->modalDescription(fn (NotificationCampaign $record): string => __("admin.notifications.confirm.{$name}", [
                'count' => app(Notifications::class)->audience($record)->count(),
            ]))
            ->action(function (NotificationCampaign $record) use ($name, $do): void {
                abort_unless(auth('admin')->user()->can($name, $record), 403);

                try {
                    $over = $do(app(Notifications::class), $record)?->skipped_count ?? 0;
                } catch (DomainException $refusal) {
                    Notification::make()->title($refusal->getMessage())->danger()->send();

                    return;
                }

                // Budget de SMS du jour dépassé (campagne par SMS seulement) : la campagne s'est arrêtée là, et le dit.
                Notification::make()
                    ->title(__("admin.notifications.done.{$name}"))
                    ->body($over > 0 ? __('admin.notifications.over_budget', ['count' => $over]) : null)
                    ->status($over > 0 ? 'warning' : 'success')
                    ->send();
            });

        return $table
            ->recordTitleAttribute('title')
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label(__('admin.notifications.campaign_column'))
                    ->weight(FontWeight::Bold)
                    ->searchable(),
                TextColumn::make('target')
                    ->label(__('admin.notifications.target'))
                    ->formatStateUsing(fn (NotificationCampaign $record): string => $record->target === 'city'
                        ? __('admin.notifications.city_named', ['city' => $record->target_city])
                        : __("admin.notifications.targets.{$record->target}")),
                TextColumn::make('channel')
                    ->label(__('admin.notifications.channel'))
                    ->formatStateUsing(fn (string $state): string => __("admin.notifications.channels.{$state}")),
                TextColumn::make('scheduled_at')
                    ->label(__('admin.notifications.date'))
                    ->dateTime('d/m/Y H:i', config('duel.timezone')),
                TextColumn::make('sent_count')
                    ->label(__('admin.notifications.sent'))
                    ->numeric() // « 8 420 », comme la démo
                    ->description(fn (NotificationCampaign $record): ?string => $record->skipped_count > 0
                        ? __('admin.notifications.skipped', ['count' => $record->skipped_count])
                        : null)
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label(__('admin.notifications.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.notifications.statuses.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'sent' => 'success',
                        'scheduled' => 'info', // couleurs de la démo (ST)
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.notifications.status'))
                    ->options(collect(self::STATUSES)->mapWithKeys(fn (string $status) => [$status => __("admin.notifications.statuses.{$status}")])->all()),
            ])
            ->recordActions([
                EditAction::make(),
                $step('schedule', fn (Notifications $notifications, NotificationCampaign $campaign) => $notifications->schedule($campaign))->color('warning'),
                $step('send', fn (Notifications $notifications, NotificationCampaign $campaign) => $notifications->send($campaign))->color('success'),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageNotificationCampaigns::route('/'),
        ];
    }
}
