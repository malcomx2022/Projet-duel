<?php

namespace App\Filament\Resources\Coupons;

use App\Filament\Resources\Coupons\Pages\ManageCoupons;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Services\Coupons;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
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
 * Module « Coupons » de demo/admin/index.html. Les droits sont dans CouponPolicy.
 * Écarts avec la démo : le commerce se choisit parmi les commerces enregistrés ; « Expiré » se déduit de la date ;
 * « Utilisations » liste les codes de contrôle montrés aux commerçants ; un coupon déjà utilisé ne se supprime pas.
 */
class CouponResource extends Resource
{
    protected static ?string $model = Coupon::class;

    protected static ?string $slug = 'coupons';

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?int $navigationSort = 3; // Sponsors, Commerçants, Coupons, Lots, Parcours, Paiements : l'ordre de la démo

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.revenue');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.coupons.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.coupons.coupon');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.coupons.label');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['merchant', 'fr']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Le code est annoncé chez le commerçant : il ne change plus après la création.
                TextInput::make('code')
                    ->label(__('admin.coupons.code'))
                    ->required()
                    ->maxLength(32)
                    ->regex('/^[A-Z0-9]+(-[A-Z0-9]+)*$/')
                    ->unique(ignoreRecord: true)
                    ->disabledOn('edit'),
                Select::make('merchant_id')
                    ->label(__('admin.coupons.merchant'))
                    ->relationship('merchant', 'name')
                    ->required(),
                TextInput::make('discount')
                    ->label(__('admin.coupons.discount'))
                    ->required()
                    ->maxLength(150),
                TextInput::make('max_uses')
                    ->label(__('admin.coupons.max_uses_field'))
                    ->integer()
                    ->minValue(1)
                    ->maxValue(100000)
                    ->required(),
                DatePicker::make('expires_on')
                    ->label(__('admin.coupons.expires_on_field'))
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        $can = fn (Coupon $record): bool => auth('admin')->user()->can('update', $record);

        return $table
            ->recordTitleAttribute('code')
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')
                    ->label(__('admin.coupons.code'))
                    ->weight(FontWeight::Bold)
                    ->searchable(),
                TextColumn::make('merchant.name')
                    ->label(__('admin.coupons.merchant')),
                TextColumn::make('fr.discount')
                    ->label(__('admin.coupons.discount')),
                TextColumn::make('uses_count')
                    ->label(__('admin.coupons.uses'))
                    ->numeric() // « 8 420 », comme la démo
                    ->alignEnd(),
                TextColumn::make('max_uses')
                    ->label(__('admin.coupons.max_uses'))
                    ->numeric() // « 8 420 », comme la démo
                    ->alignEnd(),
                TextColumn::make('expires_on')
                    ->label(__('admin.coupons.expires_on'))
                    ->date('d/m/Y'),
                TextColumn::make('state')
                    ->label(__('admin.coupons.status'))
                    ->state(fn (Coupon $record): string => $record->state())
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.coupons.statuses.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'suspended' => 'danger', // couleurs de la démo (ST)
                        default => 'gray',
                    }),
            ])
            ->filters([
                // Sur le statut affiché (Coupon::state) : « Expiré » se déduit de la date, à l'heure de Cotonou.
                SelectFilter::make('status')
                    ->label(__('admin.coupons.status'))
                    ->options(collect(['active', 'exhausted', 'suspended', 'expired'])->mapWithKeys(fn (string $state) => [$state => __("admin.coupons.statuses.{$state}")])->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $today = now(config('duel.timezone'))->toDateString();
                        $current = fn (string $status): Builder => $query->where('status', $status)->whereDate('expires_on', '>=', $today);

                        return match ($data['value'] ?? null) {
                            'expired' => $query->whereDate('expires_on', '<', $today),
                            'active' => $current('active')->whereColumn('uses_count', '<', 'max_uses'),
                            'exhausted' => $current('active')->whereColumn('uses_count', '>=', 'max_uses'),
                            'suspended' => $current('suspended'),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (Coupon $record, array $data): array => $data + ['discount' => $record->fr?->discount])
                    ->using(fn (Coupon $record, array $data): Coupon => app(Coupons::class)->save($record, $data)),
                Action::make('uses')
                    ->label(__('admin.coupons.uses_list'))
                    ->color('gray')
                    ->visible(fn (Coupon $record): bool => $record->uses_count > 0)
                    ->modalHeading(fn (Coupon $record): string => __('admin.coupons.uses_heading', ['code' => $record->code]))
                    // Date, code de contrôle et pseudo : jamais le numéro du joueur.
                    ->modalContent(fn (Coupon $record): HtmlString => new HtmlString('<ul>'.$record->redemptions()->with('player')->latest('id')->limit(100)->get()
                        ->map(fn (CouponRedemption $use): string => '<li>'.e(__('admin.coupons.use_line', [
                            'date' => $use->created_at->timezone(config('duel.timezone'))->format('d/m/Y H:i'),
                            'control' => $use->control_code,
                            'player' => $use->player?->nickname ?? __('admin.none'),
                        ])).'</li>')->implode('').'</ul>'))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('admin.merchants.close')),
                // Deux actions et non une bascule : chacune part d'un statut précis, relu sous verrou (Coupons::move).
                // Un coupon expiré n'en a aucune, comme dans la démo.
                ...array_map(fn (array $move): Action => Action::make($move[0])
                    ->label(__("admin.coupons.{$move[0]}"))
                    ->color($move[2] === 'suspended' ? 'danger' : 'success')
                    ->visible(fn (Coupon $record): bool => $can($record) && ! $record->isExpired() && $record->status === $move[1])
                    ->requiresConfirmation()
                    ->action(function (Coupon $record) use ($can, $move): void {
                        abort_unless($can($record), 403);

                        try {
                            app(Coupons::class)->move($record, $move[1], $move[2]);
                        } catch (DomainException $refused) {
                            Notification::make()->title($refused->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title(__('admin.coupons.'.($move[2] === 'active' ? 'reactivated' : 'suspended')))->success()->send();
                    }), [['suspend', 'active', 'suspended'], ['reactivate', 'suspended', 'active']]),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCoupons::route('/'),
        ];
    }
}
