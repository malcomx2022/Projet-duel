<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Resources\AuditLogs\Pages\ManageAuditLogs;
use App\Models\AuditLog;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Module « Journal » de demo/admin/index.html : Date, Auteur, Action. Aucune action d'écriture. */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $slug = 'audit-logs';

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
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('audit_logs.action', 'ilike', "%{$search}%")),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAuditLogs::route('/'),
        ];
    }
}
