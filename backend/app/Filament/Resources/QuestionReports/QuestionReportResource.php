<?php

namespace App\Filament\Resources\QuestionReports;

use App\Filament\Resources\QuestionReports\Pages\ManageQuestionReports;
use App\Models\Question;
use App\Models\QuestionReport;
use App\Services\QuestionReports;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Module « Signalements » de demo/admin/index.html : une ligne par question signalée, comme la démo (« 3 joueurs »).
 * Le modèle est donc Question, limité à celles qui ont un signalement. Les droits propres au module sont
 * dans QuestionPolicy (dismissReports, retireReported) ; l'accès suit AdminRole::allows('reports').
 */
class QuestionReportResource extends Resource
{
    protected static ?string $model = Question::class;

    protected static ?string $slug = 'reports';

    protected static ?int $navigationSort = 6; // Questions, Import en lot, Traductions, Saisons, Tournois, Signalements : l'ordre de la démo

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.reports.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.reports.label');
    }

    // Le modèle est Question, mais ce module a ses propres droits : on ne passe pas par ceux du module Questions.
    public static function canViewAny(): bool
    {
        return auth('admin')->user()?->role->allows('reports') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('reports')
            ->with(['fr', 'reports'])
            ->withMax('reports', 'created_at');
    }

    /**
     * Les signalements que la ligne montre : ceux qui sont ouverts, sinon ceux déjà traités.
     *
     * @return Collection<int, QuestionReport>
     */
    private static function shown(Question $question): Collection
    {
        $open = $question->reports->where('status', 'open');

        return $open->isNotEmpty() ? $open : $question->reports;
    }

    public static function table(Table $table): Table
    {
        $handle = fn (string $name, string $ability, bool $retire) => Action::make($name)
            ->label(__("admin.reports.{$name}"))
            ->visible(fn (Question $record): bool => auth('admin')->user()->can($ability, $record))
            ->action(function (Question $record) use ($name, $retire): void {
                try {
                    app(QuestionReports::class)->handle($record, auth('admin')->user(), $retire);
                } catch (DomainException $refusal) {
                    // La question a changé de statut depuis l'affichage : rien n'est traité (transaction annulée).
                    Notification::make()->title($refusal->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title(__("admin.reports.{$name}_done"))->success()->send();
            });

        return $table
            ->defaultSort('reports_max_created_at', 'desc')
            ->columns([
                TextColumn::make('reports_max_created_at')
                    ->label(__('admin.reports.date'))
                    ->dateTime('d/m/Y', config('duel.timezone'))
                    ->sortable(),
                TextColumn::make('fr.prompt')
                    ->label(__('admin.reports.question'))
                    ->weight(FontWeight::Bold)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('reasons')
                    ->label(__('admin.reports.reason'))
                    ->state(fn (Question $record): string => self::shown($record)->pluck('reason')->unique()->implode(' · '))
                    ->wrap(),
                TextColumn::make('reporters')
                    ->label(__('admin.reports.by'))
                    ->state(fn (Question $record): string => trans_choice('admin.reports.players', self::shown($record)->count())),
                TextColumn::make('report_status')
                    ->label(__('admin.reports.status'))
                    ->state(fn (Question $record): string => $record->reports->contains('status', 'open') ? 'open' : 'handled')
                    ->formatStateUsing(fn (string $state): string => __("admin.reports.statuses.{$state}"))
                    ->badge()
                    ->color(fn (string $state): string => $state === 'open' ? 'warning' : 'success'), // Traité en vert, comme la démo
            ])
            ->filters([
                SelectFilter::make('report_status')
                    ->label(__('admin.reports.status'))
                    ->options(['open' => __('admin.reports.statuses.open'), 'handled' => __('admin.reports.statuses.handled')])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'open' => $query->whereHas('reports', fn (Builder $reports) => $reports->where('status', 'open')),
                        'handled' => $query->whereDoesntHave('reports', fn (Builder $reports) => $reports->where('status', 'open')),
                        default => $query,
                    }),
            ])
            ->recordActions([
                $handle('retire', 'retireReported', true)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.reports.retire_confirm')),
                $handle('dismiss', 'dismissReports', false)->color('gray'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageQuestionReports::route('/'),
        ];
    }
}
