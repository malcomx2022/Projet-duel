<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Classement des joueurs et recherche d'un adversaire de niveau proche : tous deux trient ou filtrent par niveau. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', fn (Blueprint $table) => $table->index('elo'));
    }

    public function down(): void
    {
        Schema::table('players', fn (Blueprint $table) => $table->dropIndex(['elo']));
    }
};
