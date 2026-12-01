<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 8, groupe D : coupons des commerçants (voir docs/plans/lot-8.md, « Modèle de données »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            // Un commerce qui a des coupons ne se supprime pas.
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('max_uses');
            $table->unsignedInteger('uses_count')->default(0);
            $table->date('expires_on'); // dernier jour d'utilisation, à l'heure de Cotonou
            $table->string('status')->default('active'); // active, suspended ; « Expiré » se déduit de la date
            $table->timestamps();
        });

        Schema::create('coupon_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('discount'); // « 10 % sur l'addition »
            $table->timestamps();
            $table->unique(['coupon_id', 'locale']);
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('player_id')->constrained()->cascadeOnDelete();
            $table->char('phone_hash', 64); // HMAC-SHA-256 du numéro vérifié (clé de l'application) : un usage par numéro, sans garder le numéro ici
            $table->char('control_code', 4); // montré au commerçant, retrouvé par l'équipe
            $table->timestamp('created_at');

            $table->unique(['coupon_id', 'player_id']);
            $table->unique(['coupon_id', 'phone_hash']);
        });
    }

    public function down(): void
    {
        foreach (['coupon_redemptions', 'coupon_translations', 'coupons'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
