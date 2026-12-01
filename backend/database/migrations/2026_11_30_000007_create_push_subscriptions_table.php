<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 8, groupe J : abonnements du navigateur aux notifications (Web Push).
 * Voir docs/plans/lot-8.md, « Modèle de données ». Ajout seulement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('player_id')->constrained()->cascadeOnDelete();
            // L'adresse du service de push pour cet appareil : un appareil qui change de compte garde la même ligne.
            $table->string('endpoint', 1000)->unique();
            $table->string('p256dh', 100); // clé publique de l'appareil
            $table->string('auth', 50); // secret partagé avec l'appareil
            $table->timestamp('last_used_at')->nullable(); // dernier envoi accepté par le service de push
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
