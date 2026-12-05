<?php

namespace App\Console\Commands;

use App\Models\AdminUser;
use App\Services\QuestionImporter;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class ImportQuestions extends Command
{
    protected $signature = 'questions:import
        {file : Fichier JSON ou canevas Excel (.xlsx) de contenu/questions/}
        {--author= : Adresse du membre de l\'équipe inscrit comme auteur}';

    protected $description = 'Importe des questions au statut « À valider ». Ne publie jamais : la publication passe par le valideur culturel.';

    public function handle(QuestionImporter $importer): int
    {
        $file = $this->argument('file');

        if (! is_file($file)) {
            $this->error("Fichier introuvable : {$file}");

            return self::FAILURE;
        }

        $author = AdminUser::where('email', mb_strtolower((string) $this->option('author')))->first();

        if (! $author) {
            $this->error("Auteur introuvable. Indiquez --author=adresse d'un membre de l'équipe : l'auteur d'une question ne peut pas la valider.");

            return self::FAILURE;
        }

        try {
            $result = $importer->import($file, $author);
        } catch (ValidationException $e) {
            foreach ($e->errors()['file'] ?? [] as $error) {
                $this->error($error);
            }
            $this->error('Rien n\'a été importé.');

            return self::FAILURE;
        }

        $this->info("{$result['created']} question(s) créée(s) au statut « À valider », {$result['skipped']} déjà présente(s).");

        return self::SUCCESS;
    }
}
