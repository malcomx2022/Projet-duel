<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 6 : parcours (voir docs/plans/lot-6.md, « Modèle de données »).
 * Ajout seulement ; la seule table existante touchée est players (une colonne).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creators', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type')->default('guide'); // guide, museum, historian
            $table->text('payout_contact')->nullable(); // coordonnées de reversement : jamais au journal en clair
            $table->timestamps();
        });

        Schema::create('trails', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // self_guided, guided, remote, remote_kids, group
            $table->string('theme')->nullable(); // thème de questions lié (config/duel.php)
            $table->string('icon')->default('chemin'); // identifiant de design/icones.svg, sans le préfixe
            $table->unsignedInteger('price_xof'); // ce qui est encaissé
            $table->unsignedInteger('price_eur')->nullable(); // affiché à titre indicatif hors zone CFA
            $table->foreignId('creator_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('creator_share_percent')->default(0);
            $table->char('country', 2)->default('BJ');
            $table->string('status')->default('draft'); // draft, published
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'country']);
        });

        Schema::create('trail_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trail_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('name');
            $table->text('summary')->nullable();
            $table->timestamps();
            $table->unique(['trail_id', 'locale']);
        });

        Schema::create('trail_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trail_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position'); // à partir de 1
            $table->string('qr_code')->nullable(); // secret : parcours sur place
            $table->string('answer')->nullable(); // secret : parcours à distance
            $table->foreignId('card_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['trail_id', 'position']);
        });

        Schema::create('trail_step_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trail_step_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('title');
            $table->text('story')->nullable();
            $table->text('riddle')->nullable();
            $table->timestamps();
            $table->unique(['trail_step_id', 'locale']);
        });

        Schema::create('trail_purchases', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // Un achat est une pièce comptable : il ne disparaît ni avec le parcours ni avec un joueur.
            $table->foreignId('trail_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('buyer_id')->constrained('players')->restrictOnDelete();
            $table->foreignUlid('beneficiary_id')->constrained('players')->restrictOnDelete();
            $table->foreignUlid('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->string('status')->default('pending'); // pending, active, completed, revoked
            $table->unsignedSmallInteger('steps_done')->default(0);
            // Part du créateur, figée quand le paiement réussit.
            $table->foreignId('creator_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('creator_share_percent')->nullable();
            $table->unsignedInteger('creator_amount')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['beneficiary_id', 'trail_id']);
            $table->index(['trail_id', 'status']);
        });

        // Un joueur ne possède un parcours qu'une fois, même si deux paiements réussissent en même temps.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX trail_purchases_one_owned ON trail_purchases (beneficiary_id, trail_id) WHERE status IN ('active', 'completed')");
        }

        // Jour de la dernière offre de parcours montrée après un duel (une par jour).
        Schema::table('players', fn (Blueprint $table) => $table->date('trail_offer_shown_on')->nullable());
    }

    public function down(): void
    {
        Schema::table('players', fn (Blueprint $table) => $table->dropColumn('trail_offer_shown_on'));

        foreach (['trail_purchases', 'trail_step_translations', 'trail_steps', 'trail_translations', 'trails', 'creators'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
