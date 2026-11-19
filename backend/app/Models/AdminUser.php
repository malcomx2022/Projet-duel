<?php

namespace App\Models;

use App\Enums\AdminRole;
use App\Enums\AdminStatus;
use App\Models\Concerns\Auditable;
use Database\Factories\AdminUserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Membre de l'équipe : se connecte au panneau /admin, jamais à l'API du jeu. */
class AdminUser extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<AdminUserFactory> */
    use Auditable, HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery;

    protected $fillable = ['name', 'email', 'password', 'role', 'status'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => AdminRole::class,
            'status' => AdminStatus::class,
        ];
    }

    public function auditIdentity(): array
    {
        return ['email' => $this->email];
    }

    // Le jeton « se souvenir de moi » change à chaque connexion et déconnexion : ce n'est pas une action d'administration.
    public function auditIgnored(): array
    {
        return ['created_at', 'updated_at', 'remember_token'];
    }

    // Vérifié par Filament à chaque requête : un compte invité ou suspendu est refusé, même session ouverte.
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->status === AdminStatus::Active;
    }
}
