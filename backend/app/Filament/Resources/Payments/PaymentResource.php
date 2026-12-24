<?php

namespace App\Filament\Resources\Payments;

use App\Filament\Resources\Payments\Pages\ManagePayments;
use App\Models\Payment;
use App\Models\Trail;
use App\Payments\GatewayUnavailable;
use App\Services\Payments;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Module « Paiements » de demo/admin/index.html : les transactions, en lecture seule, et trois gestes.
 * « Vérifier » interroge l'agrégateur ; « Proposer un remboursement » laisse un motif (support) ;
 * « Rembourser » enregistre un remboursement déjà fait chez l'agrégateur (administrateur seul).
 * L'accès suit AdminRole::allows('payments') ; les gestes suivent PaymentPolicy.
 */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static ?string $slug = 'payments';

    protected static ?int $navigationSort = 6; // Sponsors, Commerçants, Coupons, Lots, Parcours, Paiements : l'ordre de la démo

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.revenue');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.payments.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.payments.label');
    }

    public static function canViewAny(): bool
    {
        return auth('admin')->user()?->role->allows('payments') ?? false;
    }

    public static function canCreate(): bool
    {
        return false; // un paiement naît dans le jeu
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false; // pièce comptable
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('player');
    }

    public static function table(Table $table): Table
    {
        // Un geste refusé (statut changé entre-temps, agrégateur en panne, remboursement non confirmé) s'explique à l'écran.
        $act = fn (string $name, callable $do) => Action::make($name)
            ->label(__("admin.payments.{$name}"))
            ->visible(fn (Payment $record): bool => auth('admin')->user()->can($name, $record))
            ->action(function (Payment $record, array $data) use ($do): void {
                try {
                    $done = $do(app(Payments::class), $record, $data);
                } catch (DomainException $refusal) {
                    Notification::make()->title($refusal->getMessage())->danger()->send();

                    return;
                } catch (GatewayUnavailable) {
                    Notification::make()->title(__('admin.payments.provider_down'))->danger()->send();

                    return;
                }

                Notification::make()->title($done)->success()->send();
            });

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('admin.payments.date'))
                    ->dateTime('d/m/Y H:i', config('duel.timezone'))
                    ->sortable(),
                TextColumn::make('player.nickname')
                    ->label(__('admin.payments.payer'))
                    ->searchable(),
                TextColumn::make('product')
                    ->label(__('admin.payments.product'))
                    // ponytail: une requête par ligne de parcours (25 lignes par page) ; à charger d'un bloc si la page ralentit.
                    ->formatStateUsing(fn (string $state): string => match (true) {
                        str_starts_with($state, 'trail:') => __('admin.payments.trail_product', [
                            'name' => Trail::withTrashed()->with('fr')->find((int) substr($state, 6))?->fr?->name ?? $state,
                        ]),
                        trans()->has("admin.payments.products.{$state}") => __("admin.payments.products.{$state}"),
                        default => $state,
                    }),
                TextColumn::make('amount')
                    ->label(__('admin.payments.amount'))
                    // La devise est lue : tout part en XOF aujourd'hui, mais la colonne existe (montants entiers avec devise).
                    ->formatStateUsing(fn (int $state, Payment $record): string => $record->currency === 'XOF'
                        ? __('admin.fcfa', ['amount' => number_format($state, 0, ',', ' ')])
                        : number_format($state, 0, ',', ' ').' '.$record->currency)
                    ->sortable(),
                TextColumn::make('method')
                    ->label(__('admin.payments.method'))
                    // ponytail: codes de FedaPay jamais observés en réel (lot 5) ; un code inconnu s'affiche tel quel.
                    ->formatStateUsing(fn (string $state): string => trans()->has("admin.payments.methods.{$state}") ? __("admin.payments.methods.{$state}") : $state)
                    ->placeholder(__('admin.none')),
                TextColumn::make('provider_reference')
                    ->label(__('admin.payments.reference'))
                    ->searchable(),
                TextColumn::make('status')
                    ->label(__('admin.payments.status'))
                    ->formatStateUsing(fn (string $state): string => __("admin.payments.statuses.{$state}"))
                    ->description(fn (Payment $record): ?string => $record->status === Payment::SUCCEEDED && $record->refund_requested_at
                        ? __('admin.payments.refund_requested', ['reason' => $record->refund_reason])
                        // Deux paiements réglés pour le même parcours : le second n'a rien livré (lot 6).
                        : ($record->status === Payment::SUCCEEDED && $record->delivered_at === null ? __('admin.payments.undelivered') : null))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        Payment::SUCCEEDED => 'success',
                        Payment::FAILED => 'danger',
                        Payment::REFUNDED => 'gray',
                        default => 'warning',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.payments.status'))
                    ->options(collect([Payment::PENDING, Payment::SUCCEEDED, Payment::FAILED, Payment::REFUNDED])
                        ->mapWithKeys(fn (string $status) => [$status => __("admin.payments.statuses.{$status}")])->all()),
                Filter::make('undelivered')
                    ->label(__('admin.payments.to_refund'))
                    ->query(fn (Builder $query): Builder => $query->undelivered()),
            ])
            ->recordActions([
                $act('verify', fn (Payments $payments, Payment $payment): string => __('admin.payments.verify_done', [
                    'status' => __('admin.payments.statuses.'.$payments->sync($payment)->status),
                ])),
                $act('requestRefund', function (Payments $payments, Payment $payment, array $data): string {
                    $payments->requestRefund($payment, auth('admin')->user(), $data['reason']);

                    return __('admin.payments.requestRefund_done');
                })
                    ->color('gray')
                    ->schema([
                        Textarea::make('reason')->label(__('admin.payments.reason'))->required()->maxLength(255),
                    ]),
                $act('refund', function (Payments $payments, Payment $payment): string {
                    $payments->refund($payment, auth('admin')->user());

                    return __('admin.payments.refund_done');
                })
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.payments.refund_confirm')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePayments::route('/'),
        ];
    }
}
