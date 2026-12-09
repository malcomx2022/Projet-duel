<?php

namespace App\Filament\Pages;

use App\Enums\AdminRole;
use App\Jobs\RunBackup;
use App\Services\Audit;
use App\Services\SystemHealth;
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

/**
 * Module « État du système » de demo/admin/index.html : Service, État, Mesure, et « Lancer une sauvegarde ».
 * Réservé au rôle admin.
 */
class SystemStatus extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'system-status';

    protected static ?int $navigationSort = 1; // Clés, Points d'accès, Webhooks, Intégrations, Journal des appels, État du système, Équipe et rôles, Réglages : l'ordre de la démo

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
        return __('admin.system.label');
    }

    public function getTitle(): string
    {
        return __('admin.system.label');
    }

    public function getSubheading(): ?string
    {
        return __('admin.system.description');
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => collect(app(SystemHealth::class)->rows())->keyBy('key')->all())
            ->columns([
                TextColumn::make('service')->label(__('admin.system.columns.service'))->weight(FontWeight::SemiBold),
                TextColumn::make('state')
                    ->label(__('admin.system.columns.state'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.system.states.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'ok' => 'success',
                        'degraded' => 'warning',
                        'down' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('measure')->label(__('admin.system.columns.measure'))->wrap(),
            ])
            ->paginated(false);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backup')
                ->label(__('admin.system.backup.action'))
                ->requiresConfirmation()
                ->modalDescription(__('admin.system.backup.confirm'))
                ->action(function (): void {
                    abort_unless(static::canAccess(), 403);

                    Audit::record('backup.requested');
                    RunBackup::dispatch();

                    Notification::make()->title(__('admin.system.backup.started'))->success()->send();
                }),
        ];
    }
}
