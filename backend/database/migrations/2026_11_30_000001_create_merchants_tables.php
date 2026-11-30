<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 8, groupe C : commerçants et QR (voir docs/plans/lot-8.md, « Modèle de données »).
 * La table s'appelle merchants, et non partners : « partner » désigne déjà les clients de l'API.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('city');
            $table->char('country', 2)->default('BJ');
            $table->string('tier')->default('partner'); // partner, featured
            $table->unsignedInteger('price'); // montant entier, réglé hors du jeu
            $table->char('currency', 3)->default('XOF');
            $table->string('qr_code', 32)->unique(); // lisible, imprimé sous le QR
            $table->string('qr_token', 64); // tiré au hasard, porté par le QR : le code seul ne suffit pas
            $table->string('status')->default('pending'); // pending, active
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('merchant_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('player_id')->constrained()->cascadeOnDelete();
            $table->date('scanned_on'); // jour de Cotonou
            $table->timestamp('created_at')->index(); // purge après 90 jours

            // Un passage par joueur, par commerce et par jour.
            $table->unique(['merchant_id', 'player_id', 'scanned_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_scans');
        Schema::dropIfExists('merchants');
    }
};
