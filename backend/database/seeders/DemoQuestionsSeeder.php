<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use App\Models\Question;
use App\Services\QuestionImporter;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Développement seulement : importe les 12 questions de la démo et les publie, pour pouvoir jouer sur le poste.
 * Ces questions n'ont ni source ni accord du valideur : ce seeder refuse de tourner hors de l'environnement local.
 *
 *   php artisan db:seed --class=DemoQuestionsSeeder
 */
class DemoQuestionsSeeder extends Seeder
{
    public function run(QuestionImporter $importer): void
    {
        // « staging » est la recette (lot 4) : on doit pouvoir y jouer un duel avant que la vraie banque existe.
        if (! app()->environment('local', 'staging')) {
            throw new RuntimeException("DemoQuestionsSeeder ne tourne qu'en environnement local ou en recette : il publie des questions non validées.");
        }

        $author = AdminUser::orderBy('id')->first()
            ?? throw new RuntimeException("Créez d'abord un compte d'administration : php artisan admin:create");

        $importer->import(base_path('../contenu/questions/saison-vodun.json'), $author, requireSource: false);

        Question::where('ref', 'like', 'vodun-%')->where('status', 'pending')->update(['status' => 'published']);
    }
}
