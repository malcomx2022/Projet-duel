<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Revue fonctionnelle du 12 décembre 2026 : annuler un duel débitait la ville actuelle du joueur. Un joueur qui avait
// changé de ville gardait ses points dans l'ancienne et en faisait perdre à la nouvelle. Le duel retient la ville créditée.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duels', function (Blueprint $table) {
            $table->string('city_a')->nullable();
            $table->string('city_b')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('duels', fn (Blueprint $table) => $table->dropColumn(['city_a', 'city_b']));
    }
};
