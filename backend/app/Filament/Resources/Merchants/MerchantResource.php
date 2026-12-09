<?php

namespace App\Filament\Resources\Merchants;

use App\Filament\Resources\Merchants\Pages\ManageMerchants;
use App\Models\Merchant;
use App\Services\Merchants;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * Module « Commerçants et QR » de demo/admin/index.html. Les droits sont dans MerchantPolicy.
 * « Activer » constate un règlement reçu hors du jeu, comme « Marquer payé » d'un sponsor : rien n'est encaissé ici.
 * Écarts avec la démo : le QR porte un jeton tiré au hasard, remplaçable ; « Scans » compte un passage par joueur
 * et par jour ; « Coupons » compte les coupons utilisés ; un commerce déjà scanné, ou qui a des coupons, ne se supprime pas.
 */
class MerchantResource extends Resource
{
    protected static ?string $model = Merchant::class;

    protected static ?string $slug = 'merchants';

    protected static ?string $recordTitleAttribute = 'name';

    // Après les modules existants du groupe : l'ordre de la démo (Sponsors, Commerçants, …) demanderait de les renuméroter.
    protected static ?int $navigationSort = 2; // Sponsors, Commerçants, Coupons, Lots, Parcours, Paiements : l'ordre de la démo

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.revenue');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.merchants.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.merchants.merchant');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.merchants.label');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('scans')->withSum('coupons', 'uses_count');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('admin.merchants.name'))
                    ->required()
                    ->maxLength(150),
                TextInput::make('city')
                    ->label(__('admin.merchants.city'))
                    ->required()
                    ->maxLength(100),
                Select::make('tier')
                    ->label(__('admin.merchants.tier'))
                    ->options(collect(Merchant::TIERS)->map(fn (int $price, string $tier): string => __("admin.merchants.tiers.{$tier}"))->all())
                    ->required(),
                // Le code est imprimé sous le QR : il ne change plus après la création.
                TextInput::make('qr_code')
                    ->label(__('admin.merchants.code_field'))
                    ->required()
                    ->maxLength(32)
                    ->regex('/^[A-Z0-9]+(-[A-Z0-9]+)*$/')
                    ->unique(ignoreRecord: true)
                    ->disabledOn('edit'),
                // À la création, le prix est celui de la formule ; il se corrige ensuite, fiche par fiche.
                TextInput::make('price')
                    ->label(__('admin.merchants.price'))
                    ->integer()
                    ->minValue(0)
                    ->required()
                    ->visibleOn('edit'),
            ]);
    }

    public static function table(Table $table): Table
    {
        $can = fn (Merchant $record): bool => auth('admin')->user()->can('update', $record);

        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.merchants.merchant_column'))
                    ->weight(FontWeight::Bold)
                    ->searchable(),
                TextColumn::make('city')
                    ->label(__('admin.merchants.city')),
                TextColumn::make('tier')
                    ->label(__('admin.merchants.tier'))
                    ->formatStateUsing(fn (string $state): string => __("admin.merchants.tiers.{$state}")),
                TextColumn::make('qr_code')
                    ->label(__('admin.merchants.code'))
                    ->fontFamily('mono'),
                TextColumn::make('scans_count')
                    ->label(__('admin.merchants.scans'))
                    ->numeric() // « 8 420 », comme la démo
                    ->alignEnd(),
                TextColumn::make('coupons_sum_uses_count')
                    ->label(__('admin.merchants.coupons'))
                    ->numeric() // « 8 420 », comme la démo
                    ->default(0)
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label(__('admin.merchants.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.merchants.statuses.{$state}"))
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'warning'), // En attente en jaune, comme la démo
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.merchants.status'))
                    ->options(['pending' => __('admin.merchants.statuses.pending'), 'active' => __('admin.merchants.statuses.active')]),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('qr')
                    ->label(__('admin.merchants.qr'))
                    ->color('gray')
                    ->modalHeading(fn (Merchant $record): string => __('admin.merchants.qr_heading', ['name' => $record->name]))
                    // L'adresse porte le jeton : c'est ce qui est imprimé, lisible par toute personne devant l'affiche.
                    ->modalContent(fn (Merchant $record): HtmlString => new HtmlString(sprintf(
                        '<div style="text-align:center"><img src="%s" alt="%s" width="240" height="240" style="display:inline-block;background:#fff;padding:12px">'
                        .'<p style="font-weight:700;margin-top:12px">%s</p><p style="font-size:12px;word-break:break-all;margin-top:4px">%s</p></div>',
                        app(Merchants::class)->qrImage($record),
                        e(__('admin.merchants.qr')),
                        e($record->qr_code),
                        e(app(Merchants::class)->url($record)),
                    )))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('admin.merchants.close')),
                Action::make('activate')
                    ->label(__('admin.merchants.activate'))
                    ->color('success')
                    ->visible(fn (Merchant $record): bool => $can($record) && $record->status === 'pending')
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.merchants.activate_confirm'))
                    ->action(function (Merchant $record) use ($can): void {
                        abort_unless($can($record), 403);

                        try {
                            app(Merchants::class)->activate($record);
                        } catch (DomainException $refusal) {
                            Notification::make()->title($refusal->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title(__('admin.merchants.activated'))->success()->send();
                    }),
                Action::make('rotate')
                    ->label(__('admin.merchants.rotate'))
                    ->color('gray')
                    ->visible($can)
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.merchants.rotate_confirm'))
                    ->action(function (Merchant $record) use ($can): void {
                        abort_unless($can($record), 403);
                        app(Merchants::class)->rotateToken($record);

                        Notification::make()->title(__('admin.merchants.rotated'))->success()->send();
                    }),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageMerchants::route('/'),
        ];
    }
}
