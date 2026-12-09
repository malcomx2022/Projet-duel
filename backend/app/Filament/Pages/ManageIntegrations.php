<?php

namespace App\Filament\Pages;

use App\Enums\AdminRole;
use App\Services\Integrations;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

/**
 * Module « Intégrations » de demo/admin/index.html : Service, Usage, Mode, Dernier test, État, et « Tester la connexion ».
 * Réservé au rôle admin. Écarts avec la démo :
 *  - pas de « Passer en production » : le mode suit les clés posées dans l'environnement du serveur (FEDAPAY_ENVIRONMENT,
 *    SMS_DRIVER…). Le basculer d'ici mettrait le mode production face à des clés de test ;
 *  - pas de ligne WhatsApp Business : le robot de défi n'est pas construit, il n'y a rien à tester.
 */
class ManageIntegrations extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'integrations';

    protected static ?int $navigationSort = -1; // Clés, Points d'accès, Webhooks, Intégrations, Journal des appels, État du système, Équipe et rôles, Réglages : l'ordre de la démo

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->role === AdminRole::Admin;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.technical');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.integrations.label');
    }

    public function getTitle(): string
    {
        return __('admin.integrations.label');
    }

    public function getSubheading(): ?string
    {
        return __('admin.integrations.description');
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => collect(app(Integrations::class)->rows())->keyBy('key')->all())
            ->columns([
                TextColumn::make('service')
                    ->label(__('admin.integrations.columns.service'))
                    ->state(fn (array $record): string => __("admin.integrations.services.{$record['key']}.name"))
                    ->weight(FontWeight::SemiBold),
                TextColumn::make('usage')
                    ->label(__('admin.integrations.columns.usage'))
                    ->state(fn (array $record): string => __("admin.integrations.services.{$record['key']}.usage")),
                TextColumn::make('mode')
                    ->label(__('admin.integrations.columns.mode'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.integrations.modes.{$state}"))
                    ->color(fn (string $state): string => $state === 'production' ? 'success' : 'warning')
                    ->placeholder(__('admin.none')),
                TextColumn::make('tested_at')
                    ->label(__('admin.integrations.columns.tested_at'))
                    ->formatStateUsing(fn (string $state): string => Carbon::parse($state)->timezone(config('duel.timezone'))->format('d/m/Y H:i'))
                    ->placeholder(__('admin.integrations.never')),
                TextColumn::make('state')
                    ->label(__('admin.integrations.columns.state'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.integrations.states.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'ok' => 'success',
                        'error' => 'danger',
                        'untested' => 'warning',
                        default => 'gray',
                    }),
            ])
            ->recordActions([
                Action::make('test')
                    ->label(__('admin.integrations.test'))
                    ->button()
                    ->action(function (array $record): void {
                        abort_unless(static::canAccess(), 403);

                        $ok = app(Integrations::class)->test($record['key']);
                        $service = __("admin.integrations.services.{$record['key']}.name");

                        Notification::make()
                            ->title(__('admin.integrations.'.($ok ? 'test_ok' : 'test_failed'), ['service' => $service]))
                            ->status($ok ? 'success' : 'danger')
                            ->send();
                    }),
            ])
            ->paginated(false);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }
}
