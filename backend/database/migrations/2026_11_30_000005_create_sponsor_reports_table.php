<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 8, groupe H : rapports sponsors (voir docs/plans/lot-8.md, constats 23 à 28).
 * Le bilan d'un sponsor se fige à la clôture de sa saison ; une clé d'API liée à un sponsor ne lit que son bilan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsor_reports', function (Blueprint $table) {
            $table->id();
            // Unique : une ligne de sponsor vaut pour une saison, donc un bilan par sponsor.
            $table->foreignId('sponsor_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('season_id')->constrained();
            $table->json('metrics'); // mesures d'audience et tournois, figés à la clôture ; jamais les lots
            $table->timestamp('frozen_at');
            $table->timestamps();
        });

        Schema::table('api_keys', function (Blueprint $table) {
            // Nul : la clé ne lit aucun bilan. Sponsor supprimé : la clé redevient sans sponsor.
            $table->foreignId('sponsor_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('api_keys', fn (Blueprint $table) => $table->dropConstrainedForeignId('sponsor_id'));
        Schema::dropIfExists('sponsor_reports');
    }
};
