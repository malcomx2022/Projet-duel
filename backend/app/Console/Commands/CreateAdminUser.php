<?php

namespace App\Console\Commands;

use App\Enums\AdminRole;
use App\Enums\AdminStatus;
use App\Models\AdminUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateAdminUser extends Command
{
    protected $signature = 'admin:create {email : Adresse du compte} {--name=Administrateur : Nom affiché}';

    protected $description = "Crée un compte d'administration actif (rôle admin). Le mot de passe est demandé, jamais écrit.";

    public function handle(): int
    {
        $email = mb_strtolower($this->argument('email'));
        $password = (string) $this->secret('Mot de passe (12 caractères au moins)');

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            ['email' => 'required|email|unique:admin_users,email', 'password' => 'required|min:12'],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if ($password !== (string) $this->secret('Confirmer le mot de passe')) {
            $this->error('Les deux saisies ne correspondent pas.');

            return self::FAILURE;
        }

        // Le modèle hache le mot de passe et écrit lui-même au journal d'audit (trait Auditable).
        AdminUser::create([
            'name' => $this->option('name'),
            'email' => $email,
            'password' => $password,
            'role' => AdminRole::Admin,
            'status' => AdminStatus::Active,
            'password_changed_at' => now(), // mot de passe choisi par son titulaire : rien à changer
        ]);

        $this->info("Compte créé : {$email}. La double authentification s'active à la première connexion.");

        return self::SUCCESS;
    }
}
