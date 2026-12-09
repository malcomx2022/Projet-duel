<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Resources\AuditLogs\Pages\ManageAuditLogs;
use App\Models\AuditLog;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

/** Module « Journal » de demo/admin/index.html : Date, Auteur, Action. Aucune action d'écriture. */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $slug = 'audit-logs';

    protected static ?int $navigationSort = 2; // Tableau de bord, Rapports sponsors, Journal : l'ordre de la démo

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.steering');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.audit.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.audit.label');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withActorName();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('audit_logs.id', 'desc') // de la plus récente à la plus ancienne
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('admin.audit.date'))
                    ->dateTime('d/m/Y H:i', 'Africa/Porto-Novo'),
                TextColumn::make('actor_name')
                    ->label(__('admin.audit.actor'))
                    ->weight('bold')
                    ->default(__('admin.audit.system')),
                TextColumn::make('action')
                    ->label(__('admin.audit.action'))
                    ->formatStateUsing(fn (string $state): string => trans()->has("admin.audit.actions.{$state}")
                        ? __("admin.audit.actions.{$state}")
                        : $state)
                    ->description(fn (AuditLog $record): string => $record->summary())
                    ->wrap()
                    // Cherche ce que l'écran montre : le libellé de l'action et l'auteur, en plus du code.
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                        ->where('audit_logs.action', 'ilike', "%{$search}%")
                        ->orWhere('admin_users.name', 'ilike', "%{$search}%")
                        ->orWhereIn('audit_logs.action', collect(Arr::dot(__('admin.audit.actions')))
                            ->filter(fn (string $label): bool => str_contains(mb_strtolower($label), mb_strtolower($search)))
                            ->keys()->all()))),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAuditLogs::route('/'),
        ];
    }
}
