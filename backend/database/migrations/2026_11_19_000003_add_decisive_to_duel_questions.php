<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** La question décisive d'un duel à égalité se reconnaît à cette marque, pas à sa position. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duel_questions', function (Blueprint $table) {
            $table->boolean('decisive')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('duel_questions', fn (Blueprint $table) => $table->dropColumn('decisive'));
    }
};
