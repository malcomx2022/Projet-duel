<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 2 : ce qui manquait au schéma de départ pour faire tourner le moteur de duel.
 * Ajouts seulement ; aucune table existante n'est recréée (voir docs/plans/lot-2.md, « Migrations »).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Fige le tirage du défi du jour : une question publiée ou retirée à midi ne le change pas.
        Schema::create('daily_challenges', function (Blueprint $table) {
            $table->id();
            $table->date('played_on'); // jour de Cotonou
            $table->char('country', 2)->default('BJ');
            $table->jsonb('question_ids');
            $table->timestamps();
            $table->unique(['played_on', 'country']);
        });

        // La ligne se crée à l'envoi de la question : c'est elle qui horodate, à la milliseconde.
        Schema::table('duel_answers', function (Blueprint $table) {
            $table->timestamp('served_at', 3)->useCurrent();
            $table->timestamp('answered_at', 3)->nullable();
            $table->unsignedInteger('elapsed_ms')->nullable()->change();
        });

        Schema::table('duels', function (Blueprint $table) {
            // Duel différé et défi par lien : la partie enregistrée que l'on rejoue
            $table->foreignUlid('source_duel_id')->nullable()->constrained('duels');
            $table->foreignId('daily_challenge_id')->nullable()->constrained();
            // Écran de résultat, et restitution quand un duel suspect est annulé (lot 3)
            $table->integer('elo_delta_a')->nullable();
            $table->integer('elo_delta_b')->nullable();
            $table->unsignedInteger('city_points_a')->nullable();
            $table->unsignedInteger('city_points_b')->nullable();
            // PostgreSQL n'indexe pas les clés étrangères
            $table->index('player_a_id');
            $table->index('player_b_id');
            // Défi du jour : une tentative par joueur
            $table->unique(['daily_challenge_id', 'player_a_id']);
        });

        Schema::table('players', function (Blueprint $table) {
            $table->date('streak_joker_used_on')->nullable();
            // Compte de l'équipe qui enregistre des parties avant le lancement : hors classements et hors lots
            $table->boolean('is_staff')->default(false);
        });

        Schema::table('player_cards', function (Blueprint $table) {
            $table->foreignUlid('duel_id')->nullable()->constrained()->nullOnDelete();
        });

        // Référence du fichier de contenu (« vodun-001 ») : évite les doublons à l'import
        Schema::table('questions', function (Blueprint $table) {
            $table->string('ref', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('questions', fn (Blueprint $table) => $table->dropColumn('ref'));
        Schema::table('player_cards', fn (Blueprint $table) => $table->dropConstrainedForeignId('duel_id'));
        Schema::table('players', fn (Blueprint $table) => $table->dropColumn(['streak_joker_used_on', 'is_staff']));

        Schema::table('duels', function (Blueprint $table) {
            $table->dropUnique(['daily_challenge_id', 'player_a_id']);
            $table->dropIndex(['player_a_id']);
            $table->dropIndex(['player_b_id']);
            $table->dropConstrainedForeignId('source_duel_id');
            $table->dropConstrainedForeignId('daily_challenge_id');
            $table->dropColumn(['elo_delta_a', 'elo_delta_b', 'city_points_a', 'city_points_b']);
        });

        // elapsed_ms reste nul : le remettre obligatoire échouerait sur les questions envoyées sans réponse.
        Schema::table('duel_answers', fn (Blueprint $table) => $table->dropColumn(['served_at', 'answered_at']));

        Schema::dropIfExists('daily_challenges');
    }
};
