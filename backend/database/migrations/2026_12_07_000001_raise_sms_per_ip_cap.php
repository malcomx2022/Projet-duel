<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Décision du 7 décembre 2026 : 10 codes par jour et par adresse bloquaient les abonnés d'un même opérateur mobile
// (une adresse partagée par des milliers de joueurs). Le coût reste borné par le plafond global ; un réglage déjà
// changé par l'équipe n'est pas touché.
return new class extends Migration
{
    public function up(): void
    {
        $this->move(10, 200);
    }

    public function down(): void
    {
        $this->move(200, 10);
    }

    private function move(int $from, int $to): void
    {
        DB::table('settings')->where('key', 'sms.per_ip_per_day')->where('value', json_encode($from))
            ->update(['value' => json_encode($to), 'updated_at' => now()]);
        Cache::forget('settings'); // clé de App\Services\Settings
    }
};
