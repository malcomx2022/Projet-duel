<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 8, groupe I : campagnes de notifications (voir docs/plans/lot-8.md, « Modèle de données »).
 * Ajout seulement ; la seule table existante touchée est players (une colonne).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('title', 100);
            $table->string('message');
            $table->string('locale', 5)->default('fr'); // une campagne ne part qu'aux joueurs de sa langue
            $table->char('country', 2)->default('BJ'); // édition du jeu
            $table->string('target'); // all, inactive_7d, city, diaspora, trail_buyers
            $table->string('target_city')->nullable();
            $table->string('channel')->default('sms'); // sms, push, whatsapp ; seul le SMS s'envoie dans ce groupe
            $table->timestamp('scheduled_at')->nullable();
            $table->string('status')->default('draft'); // draft, scheduled, sent
            $table->unsignedInteger('recipients_count')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            // Une campagne envoyée ne se supprime pas.
            $table->foreignId('campaign_id')->constrained('notification_campaigns')->restrictOnDelete();
            $table->foreignUlid('player_id')->constrained()->cascadeOnDelete();
            $table->string('channel');
            $table->date('sent_on'); // jour de Cotonou
            $table->unsignedSmallInteger('slot'); // place du jour du joueur, tous canaux réunis : 1, 2…
            $table->string('status')->default('pending'); // pending (place prise), sent (remis au canal)
            $table->timestamp('created_at');

            // Le plafond par joueur et par jour : deux campagnes simultanées ne prennent pas la même place.
            $table->unique(['player_id', 'sent_on', 'slot']);
            // Une campagne ne joint un joueur qu'une fois, même si sa tâche est rejouée.
            $table->unique(['campaign_id', 'player_id']);
            // Budget quotidien de SMS de campagne.
            $table->index(['sent_on', 'channel']);
        });

        // Accord du joueur pour recevoir des messages : vide par défaut, aucun SMS de campagne sans lui.
        Schema::table('players', fn (Blueprint $table) => $table->timestamp('notifications_opt_in_at')->nullable());

        // Budget quotidien de SMS de campagne, séparé des plafonds du code de vérification (sms.*).
        DB::table('settings')->insertOrIgnore([
            'key' => 'notifications.sms_per_day', 'value' => json_encode(500), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::forget('settings'); // clé de App\Services\Settings
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('notification_campaigns');
        Schema::table('players', fn (Blueprint $table) => $table->dropColumn('notifications_opt_in_at'));
        DB::table('settings')->where('key', 'notifications.sms_per_day')->delete();
        Cache::forget('settings');
    }
};
