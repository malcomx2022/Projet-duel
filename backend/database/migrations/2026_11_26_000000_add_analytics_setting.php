<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Lot 4, groupe D : le réglage qui coupe la mesure de l'audience. Créé par migration, comme les plafonds de SMS :
// un réglage lu par le jeu ne dépend pas du seeder.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->insertOrIgnore([
            'key' => 'analytics.enabled', 'value' => json_encode(true), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::forget('settings'); // clé de App\Services\Settings
    }

    public function down(): void
    {
        // Le réglage reste : sans lui, la mesure serait simplement coupée.
    }
};
