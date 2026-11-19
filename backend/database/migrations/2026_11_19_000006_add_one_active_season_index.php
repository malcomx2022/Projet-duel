<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Lot 3 : une seule saison active par pays. La base le garantit elle-même ; l'administration le vérifie
 * avant, pour donner un message lisible (App\Services\Seasons::activate).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE UNIQUE INDEX seasons_one_active ON seasons (country) WHERE status = 'active'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS seasons_one_active');
    }
};
