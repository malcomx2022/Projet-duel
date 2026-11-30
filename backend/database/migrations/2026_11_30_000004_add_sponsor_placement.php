<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 8, groupe G : emplacement du sponsor dans le jeu (voir docs/plans/lot-8.md, constat 24).
 * Le logo du sponsor principal de la saison s'affiche sur l'accueil et sur le classement des villes ;
 * chaque fois que le serveur le sert, il le note : une ligne par joueur, par jour et par emplacement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sponsors', function (Blueprint $table) {
            $table->string('logo_path')->nullable(); // sur le disque « public », dossier sponsors/
            $table->string('theme')->nullable(); // thème sponsorisé, pour le bilan (groupe H)
        });

        Schema::create('sponsor_exposures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sponsor_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('player_id')->constrained()->cascadeOnDelete();
            $table->string('placement', 20); // home, leaderboard
            $table->date('seen_on'); // jour de Cotonou
            $table->timestamp('created_at');

            $table->unique(['sponsor_id', 'player_id', 'placement', 'seen_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsor_exposures');
        Schema::table('sponsors', fn (Blueprint $table) => $table->dropColumn(['logo_path', 'theme']));
    }
};
