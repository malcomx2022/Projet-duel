<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 4 : vérification du téléphone (voir docs/plans/lot-4.md, « Migrations »).
 * Ajouts seulement ; aucune table existante n'est recréée.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Un code en attente par demande. Le code lui-même n'est jamais écrit : seulement son empreinte.
        Schema::create('phone_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('player_id')->constrained()->cascadeOnDelete();
            $table->string('phone'); // format international (E.164)
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['player_id', 'created_at']);
        });

        // Un numéro vérifié appartient à un seul compte : la base le garantit elle-même.
        DB::statement('CREATE UNIQUE INDEX players_verified_phone_unique ON players (phone) WHERE phone_verified_at IS NOT NULL AND deleted_at IS NULL');

        // Joueurs actifs du tableau de bord (relevé à la relecture du lot 3).
        Schema::table('duel_answers', fn (Blueprint $table) => $table->index('served_at'));

        // Plafonds d'envoi de SMS, lus à chaque demande de code : créés ici, pas seulement par le seeder.
        $now = now();
        DB::table('settings')->insertOrIgnore(array_map(
            fn (string $key, int $value) => ['key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now],
            ['sms.per_phone_per_day', 'sms.per_player_per_day', 'sms.per_ip_per_day', 'sms.global_per_day'],
            [3, 5, 10, 2000],
        ));
        Cache::forget('settings'); // clé de App\Services\Settings
    }

    public function down(): void
    {
        Schema::table('duel_answers', fn (Blueprint $table) => $table->dropIndex(['served_at']));
        DB::statement('DROP INDEX IF EXISTS players_verified_phone_unique');
        Schema::dropIfExists('phone_verifications');
        // Les réglages restent : les retirer casserait la demande de code.
    }
};
