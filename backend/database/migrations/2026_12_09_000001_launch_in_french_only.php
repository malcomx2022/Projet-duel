<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Revue du 9 décembre 2026 : seul le français est livré au lancement. Avec l'anglais coché, un joueur pouvait passer
// en anglais (PATCH /me) et n'avoir aucune question traduite à jouer. Un réglage déjà changé par l'équipe n'est pas touché.
return new class extends Migration
{
    public function up(): void
    {
        $this->move(['fr', 'en'], ['fr']);
    }

    public function down(): void
    {
        $this->move(['fr'], ['fr', 'en']);
    }

    private function move(array $from, array $to): void
    {
        DB::table('settings')->where('key', 'locales')->whereRaw('value = ?::jsonb', [json_encode($from)])
            ->update(['value' => json_encode($to), 'updated_at' => now()]);
        Cache::forget('settings'); // clé de App\Services\Settings
    }
};
