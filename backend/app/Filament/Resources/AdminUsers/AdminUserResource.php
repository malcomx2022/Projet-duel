<?php

namespace App\Filament\Resources\AdminUsers;

use App\Enums\AdminRole;
use App\Enums\AdminStatus;
use App\Filament\Resources\AdminUsers\Pages\ManageAdminUsers;
use App\Models\AdminUser;
use App\Services\Audit;
use Filament\Actions\Action;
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
use Illuminate\Support\Str;

/** Module « Équipe et rôles » de demo/admin/index.html. Les droits sont dans AdminUserPolicy. */
class AdminUserResource extends Resource
{
    protected static ?string $model = AdminUser::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 2; // Clés, Points d'accès, Webhooks, Intégrations, Journal des appels, État du système, Équipe et rôles, Réglages : l'ordre de la démo

    // Sans cela, Filament titre la page « Équipe Et Rôles ».
    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.groups.technical');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.team.label');
    }

    public static function getModelLabel(): string
    {
        return __('admin.team.member');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.team.label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('admin.team.name'))
                    ->required()
                    ->maxLength(255),
                Select::make('role')
                    ->label(__('admin.team.role'))
                    ->options(AdminRole::class)
                    ->required()
                    // Personne ne change son propre rôle : le dernier admin fermerait sinon Équipe, Journal
                    // et Réglages à tout le monde. Un champ désactivé n'est pas enregistré, même forcé.
                    ->disabled(fn (?AdminUser $record): bool => $record?->is(auth('admin')->user()) ?? false)
                    ->helperText(fn (?AdminUser $record): ?string => $record?->is(auth('admin')->user()) ? __('admin.team.own_role') : null),
                TextInput::make('email')
                    ->label(__('admin.team.email_field'))
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.team.name'))
                    ->weight(FontWeight::Bold)
                    ->searchable(),
                TextColumn::make('role')
                    ->label(__('admin.team.role')),
                TextColumn::make('email')
                    ->label(__('admin.team.email'))
                    ->searchable(),
                TextColumn::make('status')
                    ->label(__('admin.team.status'))
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.team.status'))
                    ->options(AdminStatus::class),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('activate')
                    ->label(fn (AdminUser $record): string => $record->status === AdminStatus::Suspended
                        ? __('admin.team.reactivate')
                        : __('admin.team.activate'))
                    ->color('success')
                    ->visible(fn (AdminUser $record): bool => auth('admin')->user()->can('activate', $record))
                    ->requiresConfirmation()
                    ->action(function (AdminUser $record): void {
                        // Un invité reçoit un mot de passe provisoire ; un compte suspendu garde le sien.
                        $password = $record->status === AdminStatus::Invited ? Str::password(16, symbols: false) : null;

                        $record->update(['status' => AdminStatus::Active] + ($password ? ['password' => $password, 'password_changed_at' => null] : []));

                        $notification = Notification::make()->title(__('admin.team.activated'))->success();

                        if ($password) {
                            $notification->body(__('admin.team.temporary_password', ['password' => $password]))->persistent();
                        }

                        $notification->send();
                    }),
                // Revue fonctionnelle du 12 décembre : un membre qui perdait son mot de passe ou son téléphone ne se réparait
                // qu'en SQL sur le serveur. Nouveau mot de passe provisoire, second facteur à refaire à la connexion suivante.
                Action::make('reset_access')
                    ->label(__('admin.team.reset_access'))
                    ->color('warning')
                    ->visible(fn (AdminUser $record): bool => auth('admin')->user()->can('resetAccess', $record))
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.team.reset_access_confirm'))
                    ->action(function (AdminUser $record): void {
                        $password = Str::password(16, symbols: false);
                        $record->forceFill([
                            'password' => $password, 'password_changed_at' => null,
                            'app_authentication_secret' => null, 'app_authentication_recovery_codes' => null,
                        ])->saveQuietly();
                        Audit::record('admin_user.access_reset', $record, null, ['name' => $record->name]);

                        Notification::make()->title(__('admin.team.access_reset'))
                            ->body(__('admin.team.temporary_password', ['password' => $password]))->persistent()->success()->send();
                    }),
                Action::make('suspend')
                    ->label(__('admin.team.suspend'))
                    ->color('danger')
                    ->visible(fn (AdminUser $record): bool => auth('admin')->user()->can('suspend', $record))
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.team.suspend_confirm'))
                    ->action(function (AdminUser $record): void {
                        $record->update(['status' => AdminStatus::Suspended]);

                        Notification::make()->title(__('admin.team.suspended'))->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAdminUsers::route('/'),
        ];
    }
}
