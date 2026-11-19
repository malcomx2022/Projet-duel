<?php

namespace App\Filament\Auth;

use Closure;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Facades\Hash;

/**
 * Profil d'un membre de l'équipe. Seul ajout à la page de Filament : le nouveau mot de passe doit différer
 * de l'actuel. Sans cela, un membre lèverait l'obligation de changer son mot de passe provisoire
 * (EnsurePasswordChanged) en ressaisissant le même, que l'administrateur qui l'a activé connaît.
 *
 * Rangée hors de app/Filament/Pages : ce répertoire est découvert par le panneau, qui en ferait une page du menu.
 */
class EditProfile extends BaseEditProfile
{
    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
            if (filled($value) && Hash::check($value, $this->getUser()->getAuthPassword())) {
                $fail(__('admin.team.password_same'));
            }
        });
    }
}
