<?php

namespace App\Filament\Pages;

use App\Enums\AdminRole;
use App\Filament\Resources\Seasons\SeasonResource;
use App\Models\Season;
use App\Services\Leaderboards;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Module « Ligues » de demo/admin/index.html : classement des villes et de la diaspora de la saison active, en lecture
 * seule (Rang, Ville, Ligue, Joueurs, Points, Part du premier). Mêmes chiffres que le jeu (Leaderboards::cities).
 * Écart avec la démo : « Clore la saison et remettre à zéro » mène au module Saisons. Les points des villes sont
 * comptés par saison, ils repartent donc de zéro à la clôture ; la clôture, elle, ne se défait pas et a ses garde-fous
 * là-bas (duels suspects à trancher, nom de la saison à retaper).
 */
class ViewLeagues extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'leagues';

    protected static ?int $navigationSort = 3; // Joueurs, Duels, Ligues, Notifications : l'ordre de la démo

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->role === AdminRole::Admin;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.community');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.leagues.label');
    }

    public function getTitle(): string
    {
        return __('admin.leagues.label');
    }

    public function getSubheading(): ?string
    {
        $season = Season::active();

        return __('admin.leagues.description').' '.($season ? __('admin.leagues.season', ['name' => $season->name]) : __('admin.leagues.no_season'));
    }

    /** @return array<string, array<string, mixed>> */
    public static function rows(): array
    {
        $leaderboards = app(Leaderboards::class);
        $players = DB::table('players')->where('status', 'active')->where('is_staff', false)->whereNull('deleted_at')
            ->groupBy('city')->selectRaw('city, count(*) as total')->pluck('total', 'city');

        $rows = collect(['home', 'diaspora'])
            ->flatMap(fn (string $kind) => collect($leaderboards->cities(null, $kind)['data'])->map(fn (array $row) => $row + ['kind' => $kind]))
            ->sort(fn (array $a, array $b) => [$b['points'], $a['city']] <=> [$a['points'], $b['city']])
            ->values();
        $top = max(1, (int) ($rows->first()['points'] ?? 0));

        return $rows->mapWithKeys(fn (array $row, int $index) => [$row['city'] => [
            'rank' => $index + 1,
            'city' => $row['city'],
            'kind' => $row['kind'],
            'players' => (int) ($players[$row['city']] ?? 0),
            'points' => $row['points'],
            'share' => (int) round(100 * $row['points'] / $top),
        ]])->all();
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => static::rows())
            ->columns([
                TextColumn::make('rank')->label(__('admin.leagues.columns.rank')),
                TextColumn::make('city')->label(__('admin.leagues.columns.city'))->weight(FontWeight::SemiBold),
                TextColumn::make('kind')
                    ->label(__('admin.leagues.columns.kind'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.leagues.kinds.{$state}"))
                    ->color(fn (string $state): string => $state === 'diaspora' ? 'info' : 'gray'),
                TextColumn::make('players')->label(__('admin.leagues.columns.players'))->numeric(),
                TextColumn::make('points')->label(__('admin.leagues.columns.points'))->numeric()->weight(FontWeight::Bold),
                TextColumn::make('share')
                    ->label(__('admin.leagues.columns.share'))
                    ->formatStateUsing(fn (int $state): string => "{$state} %"),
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
            Action::make('close')
                ->label(__('admin.leagues.close'))
                ->url(fn (): string => SeasonResource::getUrl())
                ->visible(fn (): bool => Season::active() !== null),
        ];
    }
}
