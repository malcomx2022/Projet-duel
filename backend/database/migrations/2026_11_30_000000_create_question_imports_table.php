<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 8, groupe B : import en lot de l'administration (voir docs/plans/lot-8.md, « Modèle de données »).
 * Une ligne par import, avec son rapport d'erreurs ; questions.import_id retrouve les brouillons d'un import.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('theme');
            $table->string('event')->nullable(); // nul : permanent
            $table->unsignedTinyInteger('difficulty');
            $table->unsignedSmallInteger('lines_total');
            $table->unsignedSmallInteger('created_count')->default(0);
            $table->unsignedSmallInteger('rejected_count')->default(0);
            $table->json('errors')->nullable(); // liste de { line, reason, text }
            $table->timestamps();
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('import_id')->nullable()->constrained('question_imports')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('questions', fn (Blueprint $table) => $table->dropConstrainedForeignId('import_id'));
        Schema::dropIfExists('question_imports');
    }
};
