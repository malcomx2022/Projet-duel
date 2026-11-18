<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Données de départ du lot 1 : réglages, cartes, saison Vodun.
 * Rejouable sans doublon. Le compte d'administration se crée par `php artisan admin:create`.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $settings = [
            'duel.questions' => 7,
            'duel.seconds' => 8,
            'duel.points' => 100,
            'duel.bonus_max' => 50,
            'duel.min_ms' => 400,
            'quality.rate_high' => 95,
            'quality.rate_low' => 10,
            'notifications.per_day' => 1,
            'locales' => ['fr', 'en'],
            'maintenance' => false,
            'features' => ['trails' => false, 'purchases' => false, 'tournaments' => false, 'whatsapp_bot' => false],
        ];

        // Seules les clés absentes sont créées : un réglage modifié dans l'administration n'est pas écrasé.
        DB::table('settings')->insertOrIgnore(array_map(
            fn ($key, $value) => ['key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now],
            array_keys($settings),
            $settings,
        ));

        // Les 12 cartes de demo/jeu/index.html : code, exclusive (parcours), nom fr, nom en. L'icône porte le même nom que le code.
        $cards = [
            ['cauri', false, 'Cauri', 'Cowrie'],
            ['pirogue', false, 'Pirogue de Ganvié', 'Ganvié canoe'],
            ['porte', false, 'Porte du Non-Retour', 'Door of No Return'],
            ['raphia', false, 'Zangbéto', 'Zangbéto'],
            ['requin', false, 'Requin de Béhanzin', "Béhanzin's shark"],
            ['tata', false, 'Tata Somba', 'Tata Somba'],
            ['tambour', false, 'Tambour de la Gaani', 'Gaani drum'],
            ['masque', false, 'Masque Guèlèdè', 'Guèlèdè mask'],
            ['bouclier', false, 'Agojié', 'Agojié'],
            ['calebasse', false, 'Calebasse', 'Calabash'],
            ['arbre', true, "Arbre de l'Oubli", 'Tree of Forgetting'],
            ['ananas', true, 'Ananas pain de sucre', 'Sugarloaf pineapple'],
        ];

        DB::table('cards')->upsert(
            array_map(fn ($c) => ['code' => $c[0], 'icon' => $c[0], 'exclusive' => $c[1], 'created_at' => $now, 'updated_at' => $now], $cards),
            ['code'],
            ['icon', 'exclusive', 'updated_at'],
        );

        $ids = DB::table('cards')->pluck('id', 'code');
        $translations = [];
        foreach ($cards as [$code, , $fr, $en]) {
            $translations[] = ['card_id' => $ids[$code], 'locale' => 'fr', 'name' => $fr, 'created_at' => $now, 'updated_at' => $now];
            $translations[] = ['card_id' => $ids[$code], 'locale' => 'en', 'name' => $en, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('card_translations')->upsert($translations, ['card_id', 'locale'], ['name', 'updated_at']);

        if (! DB::table('seasons')->where('name', 'Vodun')->where('starts_on', '2026-12-28')->exists()) {
            DB::table('seasons')->insert([
                'name' => 'Vodun',
                'starts_on' => '2026-12-28',
                'ends_on' => '2027-01-17',
                'event' => 'vodun_days',
                'country' => 'BJ',
                'status' => 'scheduled',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
