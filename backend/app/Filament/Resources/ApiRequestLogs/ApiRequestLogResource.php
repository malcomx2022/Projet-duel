<?php

namespace App\Filament\Resources\ApiRequestLogs;

use App\Filament\Resources\ApiRequestLogs\Pages\ManageApiRequestLogs;
use App\Models\ApiRequestLog;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

/**
 * Module « Journal des appels » de demo/admin/index.html : lecture seule (ApiRequestLogPolicy).
 * Seuls les appels faits avec une clé d'API y figurent, gardés 90 jours ; le chemin est celui de la route,
 * sans la valeur de ses paramètres.
 */
class ApiRequestLogResource extends Resource
{
    protected static ?string $model = ApiRequestLog::class;

    protected static ?string $slug = 'api-request-logs';

    protected static ?int $navigationSort = 0; // Clés, Points d'accès, Webhooks, Intégrations, Journal des appels, État du système, Équipe et rôles, Réglages : l'ordre de la démo

    protected static bool $hasTitleCaseModelLabel = false; // « Journal des appels », pas « Journal Des Appels »

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.technical');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.api_log.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.api_log.label');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc') // du plus récent au plus ancien
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('admin.api_log.time'))
                    ->dateTime('d/m/Y H:i:s', 'Africa/Porto-Novo'),
                TextColumn::make('apiKey.prefix')
                    ->label(__('admin.api_log.key'))
                    ->fontFamily('mono')
                    ->placeholder(__('admin.none')),
                TextColumn::make('method')
                    ->label(__('admin.api_log.method')),
                TextColumn::make('path')
                    ->label(__('admin.api_log.path'))
                    ->weight(FontWeight::Bold)
                    ->fontFamily('mono')
                    ->searchable(),
                TextColumn::make('duration_ms')
                    ->label(__('admin.api_log.duration'))
                    ->formatStateUsing(fn (int $state): string => __('admin.api_log.duration_ms', ['ms' => Number::format($state)]))
                    ->alignEnd(),
                TextColumn::make('status_code')
                    ->label(__('admin.api_log.code'))
                    ->badge()
                    ->color(fn (int $state): string => match (true) {
                        $state >= 500, in_array($state, [401, 403], true) => 'danger', // 401 en rouge, comme la démo
                        $state >= 400 => 'warning',
                        default => 'success',
                    }),
            ])
            ->filters([
                SelectFilter::make('status_code')
                    ->label(__('admin.api_log.code'))
                    ->options(['2' => '2xx', '4' => '4xx', '5' => '5xx'])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereBetween('status_code', [$data['value'] * 100, $data['value'] * 100 + 99])
                        : $query),
                SelectFilter::make('api_key_id')
                    ->label(__('admin.api_log.key'))
                    ->relationship('apiKey', 'name'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageApiRequestLogs::route('/'),
        ];
    }
}
