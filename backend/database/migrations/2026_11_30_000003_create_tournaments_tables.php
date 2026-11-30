<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 8, groupe E : tournois (voir docs/plans/lot-8.md, « Modèle de données »).
 * Un tournoi est une épreuve commune : chaque inscrit joue une fois la même série, pendant une fenêtre.
 * Aucune colonne de prix ni de droit d'entrée : l'inscription est gratuite (règle 2 du projet).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('season_id')->constrained();
            $table->char('country', 2)->default('BJ');
            $table->foreignId('sponsor_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status')->default('scheduled'); // scheduled, live, finished
            $table->json('question_ids')->nullable(); // série tirée à l'ouverture, pas avant
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'starts_at']);
        });

        Schema::create('tournament_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('player_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('duel_id')->nullable()->constrained('duels'); // la partie de l'épreuve, une seule
            $table->unsignedInteger('score')->default(0);
            $table->unsignedInteger('elapsed_ms')->default(0); // temps total de réponse : départage à score égal
            $table->unsignedInteger('rank')->nullable(); // figé à la clôture ; nul : non classé
            $table->timestamp('created_at'); // heure d'inscription : dernier départage

            $table->unique(['tournament_id', 'player_id']);
        });

        Schema::table('duels', function (Blueprint $table) {
            $table->foreignId('tournament_id')->nullable()->constrained();
            // Une seule partie par joueur et par tournoi : la base le garantit elle-même.
            $table->unique(['tournament_id', 'player_a_id']);
        });

        Schema::table('rewards', function (Blueprint $table) {
            // Le lot d'un tournoi est un lot du module Lots : il s'attribue d'après le classement du tournoi.
            $table->foreignId('tournament_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rewards', fn (Blueprint $table) => $table->dropConstrainedForeignId('tournament_id'));
        Schema::table('duels', function (Blueprint $table) {
            $table->dropUnique(['tournament_id', 'player_a_id']);
            $table->dropConstrainedForeignId('tournament_id');
        });
        Schema::dropIfExists('tournament_entries');
        Schema::dropIfExists('tournaments');
    }
};
