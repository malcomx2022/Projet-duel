<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 3 : ce que l'administration de base ajoute au schéma (voir docs/plans/lot-3.md, « Migrations »).
 * Ajouts seulement ; aucune table existante n'est recréée.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Classement figé à la clôture d'une saison, avant la remise des niveaux à 1200 : c'est lui qui attribue les lots.
        Schema::create('season_standings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('season_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('player_id')->constrained();
            $table->unsignedInteger('rank');
            $table->integer('elo');
            $table->string('city');
            $table->timestamps();
            $table->unique(['season_id', 'player_id']);
            $table->index(['season_id', 'rank']);
        });

        // Nul : le mot de passe est provisoire, le membre doit le changer avant d'ouvrir un module.
        Schema::table('admin_users', fn (Blueprint $table) => $table->timestamp('password_changed_at')->nullable());

        // Les comptes déjà là ont choisi leur mot de passe (commande admin:create) ou l'utilisent depuis le lot 1.
        DB::table('admin_users')->update(['password_changed_at' => now()]);

        Schema::table('question_reports', fn (Blueprint $table) => $table->timestamp('handled_at')->nullable());

        // PostgreSQL n'indexe pas les clés étrangères : signalements et recherche d'une partie enregistrée (relecture du lot 2).
        Schema::table('duel_questions', fn (Blueprint $table) => $table->index('question_id'));
        Schema::table('duel_answers', fn (Blueprint $table) => $table->index('player_id'));
    }

    public function down(): void
    {
        Schema::table('duel_answers', fn (Blueprint $table) => $table->dropIndex(['player_id']));
        Schema::table('duel_questions', fn (Blueprint $table) => $table->dropIndex(['question_id']));
        Schema::table('question_reports', fn (Blueprint $table) => $table->dropColumn('handled_at'));
        Schema::table('admin_users', fn (Blueprint $table) => $table->dropColumn('password_changed_at'));
        Schema::dropIfExists('season_standings');
    }
};
