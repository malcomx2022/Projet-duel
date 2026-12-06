<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Dernier membre à avoir écrit la question (modification, traduction d'une question à valider) :
// lui non plus ne la valide pas (règle 4, relecture par une autre personne).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('last_edited_by')->nullable()->after('author_id')->constrained('admin_users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('last_edited_by');
        });
    }
};
