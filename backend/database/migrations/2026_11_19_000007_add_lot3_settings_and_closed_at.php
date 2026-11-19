<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 3, après relecture.
 *  - Les trois réglages que le lot ajoute sont lus à la clôture de chaque duel et à l'affichage des questions.
 *    Une base déjà installée ne les aurait qu'après un `db:seed` : la migration les crée s'ils manquent,
 *    sans toucher à une valeur déjà réglée. Mêmes valeurs que DatabaseSeeder.
 *  - seasons.closed_at : l'heure de la clôture, pour savoir si les niveaux ont été remis à zéro depuis un duel.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('settings')->insertOrIgnore(array_map(
            fn (string $key, int $value) => ['key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now],
            ['quality.min_plays', 'anticheat.pair_per_hour', 'anticheat.fast_answers'],
            [30, 5, 3],
        ));
        Cache::forget('settings'); // clé de App\Services\Settings : les réglages y restent sans expiration

        Schema::table('seasons', fn (Blueprint $table) => $table->timestamp('closed_at')->nullable());
        DB::table('seasons')->where('status', 'closed')->update(['closed_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('seasons', fn (Blueprint $table) => $table->dropColumn('closed_at'));
        // Les réglages restent : les retirer casserait le moteur.
    }
};
