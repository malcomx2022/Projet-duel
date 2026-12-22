<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Import en lot par fichier Excel : le thème et la difficulté sont ceux de chaque ligne, l'import n'en porte plus un seul.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_imports', function (Blueprint $table) {
            $table->string('theme')->nullable()->change();
            $table->unsignedTinyInteger('difficulty')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Valeurs de remplissage : l'ancien schéma ne sait pas dire « selon la ligne ».
        DB::table('question_imports')->whereNull('theme')->update(['theme' => 'heritage']);
        DB::table('question_imports')->whereNull('difficulty')->update(['difficulty' => 2]);

        Schema::table('question_imports', function (Blueprint $table) {
            $table->string('theme')->nullable(false)->change();
            $table->unsignedTinyInteger('difficulty')->nullable(false)->change();
        });
    }
};
