<?php

namespace App\Providers\Filament;

use App\Http\Middleware\EnsurePasswordChanged;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('Duel Bénin')
            ->authGuard('admin')
            ->login()
            ->profile() // changement du mot de passe et gestion du second facteur
            // Double authentification par application (TOTP) obligatoire pour toute l'équipe :
            // un compte sans second facteur est renvoyé vers l'activation.
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()->brandName('Duel Bénin')],
                isRequired: true,
            )
            ->colors([
                'primary' => Color::Amber,
            ])
            // Ordre des groupes de demo/admin/index.html. Libellés par fonction : la langue n'est pas encore chargée ici.
            ->navigationGroups(array_map(
                fn (string $group) => NavigationGroup::make()->label(fn (): string => __("admin.groups.{$group}")),
                ['steering', 'content', 'community', 'revenue', 'technical'],
            ))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsurePasswordChanged::class,
            ]);
    }
}
