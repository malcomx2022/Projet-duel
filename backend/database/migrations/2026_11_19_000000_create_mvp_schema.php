<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Schéma du MVP (lots 1 à 4), créé en une fois pour que le lot 2 ne touche plus à la structure.
 * Un seul fichier : l'ordre de création suit les clés étrangères.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role'); // admin, validator, sales, support
            $table->string('status')->default('invited'); // invited, active, suspended
            // Double authentification par application : colonnes attendues par Filament 5
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('players', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('nickname', 20);
            $table->string('city')->index();
            $table->char('country', 2)->default('BJ');
            $table->string('locale', 5)->default('fr');
            $table->string('phone')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->integer('elo')->default(1200);
            $table->unsignedInteger('streak_days')->default(0);
            $table->date('last_played_on')->nullable();
            $table->string('status')->default('active'); // active, suspended
            $table->string('device_hash')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('seasons', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('event')->nullable();
            $table->char('country', 2)->default('BJ');
            $table->unsignedBigInteger('sponsor_id')->nullable(); // clé étrangère posée après sponsors
            $table->string('status')->default('draft'); // draft, scheduled, active, closed
            $table->timestamps();
        });

        Schema::create('sponsors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sector')->nullable();
            $table->string('tier'); // bronze, silver, gold
            $table->unsignedBigInteger('amount')->default(0); // montant entier, sans décimale
            $table->char('currency', 3)->default('XOF');
            $table->foreignId('season_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contact')->nullable();
            $table->string('status')->default('prospect'); // prospect, signed, paid
            $table->timestamps();
        });

        Schema::table('seasons', function (Blueprint $table) {
            $table->foreign('sponsor_id')->references('id')->on('sponsors')->nullOnDelete();
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->string('theme');
            $table->string('event')->nullable();
            $table->unsignedTinyInteger('difficulty'); // 1 à 3
            $table->unsignedTinyInteger('correct_index'); // 0 à 3
            $table->text('source')->nullable(); // obligatoire pour soumettre, pas pour un brouillon
            $table->string('status')->default('draft'); // draft, pending, published, retired
            $table->foreignId('author_id')->constrained('admin_users');
            $table->foreignId('validated_by')->nullable()->constrained('admin_users');
            $table->timestamp('validated_at')->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->char('country', 2)->default('BJ');
            $table->unsignedInteger('plays_count')->default(0);
            $table->unsignedInteger('correct_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'event', 'difficulty']);
        });

        Schema::create('question_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->text('prompt');
            $table->jsonb('answers'); // 4 textes
            $table->text('explanation')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('admin_users');
            $table->timestamps();
            $table->unique(['question_id', 'locale']);
        });

        Schema::create('duels', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('mode'); // live, async, daily
            $table->foreignId('season_id')->nullable()->constrained();
            $table->foreignUlid('player_a_id')->constrained('players');
            $table->foreignUlid('player_b_id')->nullable()->constrained('players');
            $table->unsignedBigInteger('seed');
            $table->string('state')->default('searching'); // searching, playing, finished, cancelled
            $table->unsignedInteger('score_a')->default(0);
            $table->unsignedInteger('score_b')->default(0);
            $table->foreignUlid('winner_id')->nullable()->constrained('players');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['state', 'mode']);
        });

        Schema::create('duel_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('duel_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position'); // 1 à 7
            $table->foreignId('question_id')->constrained();
            $table->timestamps();
            $table->unique(['duel_id', 'position']);
        });

        Schema::create('duel_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('duel_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('player_id')->constrained();
            $table->unsignedTinyInteger('position');
            $table->unsignedTinyInteger('answer_index')->nullable(); // nul si temps écoulé
            $table->boolean('is_correct')->default(false);
            $table->unsignedInteger('elapsed_ms'); // mesuré par le serveur
            $table->unsignedInteger('points')->default(0);
            $table->timestamps();
            // Sert aussi d'index sur duel_id (première colonne)
            $table->unique(['duel_id', 'player_id', 'position']);
        });

        Schema::create('city_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('season_id')->constrained()->cascadeOnDelete();
            $table->string('city');
            $table->char('country', 2)->default('BJ');
            $table->string('kind')->default('home'); // home, diaspora
            $table->unsignedBigInteger('points')->default(0);
            $table->timestamps();
            $table->unique(['season_id', 'city']);
        });

        Schema::create('cards', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('icon');
            $table->boolean('exclusive')->default(false);
            $table->timestamps();
        });

        Schema::create('card_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('name');
            $table->timestamps();
            $table->unique(['card_id', 'locale']);
        });

        Schema::create('player_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('player_id')->constrained()->cascadeOnDelete();
            $table->foreignId('card_id')->constrained();
            $table->timestamp('earned_at');
            $table->timestamps();
            $table->unique(['player_id', 'card_id']);
        });

        Schema::create('question_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained();
            $table->foreignUlid('player_id')->constrained();
            $table->string('reason');
            $table->string('status')->default('open'); // open, handled
            $table->foreignId('handled_by')->nullable()->constrained('admin_users');
            $table->timestamps();
            // Un joueur ne signale pas deux fois la même question
            $table->unique(['question_id', 'player_id']);
        });

        Schema::create('cheat_flags', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('duel_id')->constrained();
            $table->string('rule');
            $table->jsonb('detail')->nullable();
            $table->string('decision')->default('pending'); // pending, cancelled, cleared
            $table->timestamps();
        });

        Schema::create('rewards', function (Blueprint $table) {
            $table->id();
            $table->string('label');
            $table->foreignId('season_id')->constrained();
            $table->foreignId('sponsor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('condition')->nullable();
            $table->foreignUlid('winner_id')->nullable()->constrained('players');
            $table->string('status')->default('to_assign'); // to_assign, assigned, delivered
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type')->nullable();
            $table->string('actor_id')->nullable(); // identifiant entier ou ULID
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->string('subject_id')->nullable();
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->jsonb('value');
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        // Le journal d'audit n'est jamais modifié ni supprimé : la base elle-même le refuse.
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                -- OR REPLACE : migrate:fresh supprime les tables, pas les fonctions
                CREATE OR REPLACE FUNCTION audit_logs_immutable() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'audit_logs is append-only';
                END;
                $$ LANGUAGE plpgsql;
                CREATE TRIGGER audit_logs_no_change BEFORE UPDATE OR DELETE ON audit_logs
                    FOR EACH ROW EXECUTE FUNCTION audit_logs_immutable();
            SQL);
        }
    }

    public function down(): void
    {
        Schema::table('seasons', fn (Blueprint $table) => $table->dropForeign(['sponsor_id']));

        foreach ([
            'settings', 'audit_logs', 'rewards', 'cheat_flags', 'question_reports', 'player_cards',
            'card_translations', 'cards', 'city_scores', 'duel_answers', 'duel_questions', 'duels',
            'question_translations', 'questions', 'sponsors', 'seasons', 'players', 'admin_users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS audit_logs_immutable()');
        }
    }
};
