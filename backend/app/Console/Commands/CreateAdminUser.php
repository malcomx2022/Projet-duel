<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

        DB::transaction(function () use ($email, $password) {
            $id = DB::table('admin_users')->insertGetId([
                'name' => $this->option('name'),
                'email' => $email,
                'password' => Hash::make($password),
                'role' => 'admin',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Écriture directe : le service Audit arrive au groupe D.
            DB::table('audit_logs')->insert([
                'actor_type' => 'console',
                'action' => 'admin_user.created',
                'subject_type' => 'admin_user',
                'subject_id' => (string) $id,
                'after' => json_encode(['email' => $email, 'role' => 'admin', 'status' => 'active']),
            ]);
        });

        $this->info("Compte créé : {$email}. La double authentification s'active à la première connexion.");

        return self::SUCCESS;
    }
}
