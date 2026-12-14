<?php

namespace Database\Seeders;

use App\Services\Settings;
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
            'quality.min_plays' => 30,     // sous ce nombre de parties, le taux de réussite ne s'affiche pas
            'notifications.per_day' => 1,
            'notifications.sms_per_day' => 500, // budget quotidien de SMS de campagne (lot 8), séparé des codes de vérification
            'anticheat.pair_per_hour' => 5, // alerte à partir de ce nombre de duels entre deux mêmes comptes en une heure
            'anticheat.fast_answers' => 3,  // alerte à partir de ce nombre de réponses sous duel.min_ms dans un duel
            // Plafonds quotidiens d'envoi du code de vérification par SMS (lot 4)
            'sms.per_phone_per_day' => 3,
            'sms.per_player_per_day' => 5,
            'sms.per_ip_per_day' => 200, // une adresse d'opérateur mobile est partagée par des milliers de joueurs (décision du 7 décembre)
            'sms.global_per_day' => 2000,  // atteint, plus aucun code ne part et l'équipe est alertée
            // Français seul au lancement : un joueur passé en anglais n'aurait aucune question traduite à jouer.
            // L'anglais se coche dans Réglages le jour où il est livré (revue du 9 décembre).
            'locales' => ['fr'],
            'maintenance' => false,
            'analytics.enabled' => true,   // sans clé PostHog dans l'environnement, rien ne part de toute façon
            'payments.pending_minutes' => 30, // paiement en attente : revérifié auprès de l'agrégateur, puis abandonné (lot 5)
            'features' => ['trails' => false, 'purchases' => false, 'tournaments' => false, 'endowed_tournaments' => false, 'whatsapp_bot' => false],
            // Moteur de duel (lot 2) : mêmes clés que Settings::ENGINE_KEYS
            'duel.search_seconds' => 10,   // recherche d'un adversaire avant le duel différé
            'duel.resume_seconds' => 120,  // reprise d'un duel interrompu
            'duel.grace_ms' => 1000,       // tolérance de réseau sur l'échéance, pas sur le bonus
            'duel.elo_k' => 32,
            'duel.elo_window' => 200,      // écart de niveau accepté à l'appariement
            'duel.per_hour' => 20,         // duels par joueur et par appareil
            'duel.min_themes' => 4,
            'duel.mix' => [2, 3, 2],       // faciles, moyennes, difficiles
            'duel.event_share' => 40,      // % de questions de l'événement de la saison
            'duel.city_divisor' => 10,     // points de ville = score / 10
            'daily.questions' => 5,
            'streak.jokers_per_week' => 1,
            'reports.suspend_after' => 3,
        ];

        // Seules les clés absentes sont créées : un réglage modifié dans l'administration n'est pas écrasé.
        DB::table('settings')->insertOrIgnore(array_map(
            fn ($key, $value) => ['key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now],
            array_keys($settings),
            $settings,
        ));

        // Le cache des réglages n'expire jamais : sans cela, les clés ajoutées resteraient invisibles du jeu.
        app(Settings::class)->flush();

        // Les 12 cartes de demo/jeu/index.html, puis celles des parcours : code, exclusive (parcours), nom fr, nom en,
        // et l'icône quand elle diffère du code. Une carte exclusive ne se gagne qu'à la dernière étape d'un parcours.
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
            // Parcours « Retour à Ouidah » (à distance, diaspora) : pendant de l'Arbre de l'Oubli, gardé par la Route des Esclaves.
            ['arbre_retour', true, 'Arbre du Retour', 'Tree of Return', 'arbre'],
            // Parcours « Racines » (8 à 14 ans) : le bâton qui portait les messages des rois d'Abomey.
            ['recade', true, 'Récade royale', 'Royal recade'],
        ];

        DB::table('cards')->upsert(
            array_map(fn ($c) => ['code' => $c[0], 'icon' => $c[4] ?? $c[0], 'exclusive' => $c[1], 'created_at' => $now, 'updated_at' => $now], $cards),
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
