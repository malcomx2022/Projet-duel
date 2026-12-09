<?php

namespace App\Filament\Resources\Sponsors;

use App\Filament\Resources\Sponsors\Pages\ManageSponsors;
use App\Models\Sponsor;
use App\Models\SponsorReport;
use App\Services\Sponsors;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Module « Sponsors » de demo/admin/index.html. Les droits sont dans SponsorPolicy.
 * Le sponsor règle par virement : « Marquer payé » constate l'encaissement, il ne déclenche aucun paiement.
 * Écart avec la démo : la saison se choisit dans les saisons enregistrées, au lieu d'un texte libre.
 */
class SponsorResource extends Resource
{
    protected static ?string $model = Sponsor::class;

    protected static ?string $slug = 'sponsors';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1; // Sponsors, Commerçants, Coupons, Lots, Parcours, Paiements : l'ordre de la démo

    private const TIERS = ['bronze', 'silver', 'gold'];

    private const STATUSES = ['prospect', 'signed', 'paid'];

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.revenue');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.sponsors.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.sponsors.sponsor');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.sponsors.label');
    }

    /** @return array<string, string> */
    private static function options(array $codes, string $group): array
    {
        return collect($codes)->mapWithKeys(fn (string $code) => [$code => __("admin.sponsors.{$group}.{$code}")])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('admin.sponsors.name'))
                    ->required()
                    ->maxLength(150),
                TextInput::make('sector')
                    ->label(__('admin.sponsors.sector'))
                    ->maxLength(100),
                Select::make('tier')
                    ->label(__('admin.sponsors.tier'))
                    ->options(self::options(self::TIERS, 'tiers'))
                    ->required(),
                // Montant entier, sans décimale : le franc CFA n'en a pas.
                TextInput::make('amount')
                    ->label(__('admin.sponsors.amount_field'))
                    ->integer()
                    ->minValue(0)
                    ->required(),
                Select::make('season_id')
                    ->label(__('admin.sponsors.season'))
                    ->relationship('season', 'name')
                    // Bilan figé : la saison ne se change plus, le bilan en dépend.
                    ->disabled(fn (?Sponsor $record): bool => $record !== null && SponsorReport::where('sponsor_id', $record->id)->exists())
                    ->placeholder(__('admin.none')),
                TextInput::make('contact')
                    ->label(__('admin.sponsors.contact'))
                    ->maxLength(255),
                // Lot 8 : le logo s'affiche dans le jeu quand le sponsor est celui de la saison en cours.
                // PNG ou WebP, 50 Ko au plus (première page sous 200 Ko) ; jamais de SVG, qui peut porter du script.
                FileUpload::make('logo_path')
                    ->label(__('admin.sponsors.logo'))
                    ->helperText(__('admin.sponsors.logo_help'))
                    ->disk('public')
                    ->directory('sponsors')
                    ->acceptedFileTypes(['image/png', 'image/webp'])
                    ->maxSize(50),
                Select::make('theme')
                    ->label(__('admin.sponsors.theme'))
                    ->options(collect(config('duel.themes'))->mapWithKeys(fn (string $theme) => [$theme => __("admin.themes.{$theme}")])->all())
                    ->placeholder(__('admin.none')),
            ]);
    }

    public static function table(Table $table): Table
    {
        $mark = fn (string $name, string $ability, callable $do) => Action::make($name)
            ->label(__("admin.sponsors.{$name}"))
            ->visible(fn (Sponsor $record): bool => auth('admin')->user()->can($ability, $record))
            ->requiresConfirmation()
            ->action(function (Sponsor $record) use ($name, $do): void {
                try {
                    $do(app(Sponsors::class), $record);
                } catch (DomainException $refusal) {
                    Notification::make()->title($refusal->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title(__("admin.sponsors.{$name}_done"))->success()->send();
            });

        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.sponsors.sponsor_column'))
                    ->weight(FontWeight::Bold)
                    ->searchable(),
                TextColumn::make('sector')
                    ->label(__('admin.sponsors.sector')),
                TextColumn::make('tier')
                    ->label(__('admin.sponsors.tier'))
                    ->formatStateUsing(fn (string $state): string => __("admin.sponsors.tiers.{$state}")),
                TextColumn::make('amount')
                    ->label(__('admin.sponsors.amount'))
                    ->formatStateUsing(fn (int $state): string => __('admin.fcfa', ['amount' => number_format($state, 0, ',', ' ')]))
                    ->alignEnd(),
                TextColumn::make('season.name')
                    ->label(__('admin.sponsors.season'))
                    ->placeholder(__('admin.none')),
                TextColumn::make('status')
                    ->label(__('admin.sponsors.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.sponsors.statuses.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'paid' => 'success',
                        'signed' => 'info', // couleurs de la démo (ST)
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.sponsors.status'))
                    ->options(self::options(self::STATUSES, 'statuses')),
            ])
            ->recordActions([
                EditAction::make(),
                $mark('sign', 'sign', fn (Sponsors $sponsors, Sponsor $sponsor) => $sponsors->sign($sponsor)),
                $mark('pay', 'markPaid', fn (Sponsors $sponsors, Sponsor $sponsor) => $sponsors->markPaid($sponsor))->color('success'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSponsors::route('/'),
        ];
    }
}
