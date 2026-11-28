<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 5 : paiements (voir docs/plans/lot-5.md, « Modèle de données »).
 * Ajout seulement ; aucune table existante n'est touchée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // Un paiement est une pièce comptable : il ne disparaît pas avec le joueur.
            $table->foreignUlid('player_id')->constrained()->restrictOnDelete();
            $table->string('product'); // code du catalogue (config/payments.php)
            $table->unsignedInteger('amount'); // entier, dans l'unité de la devise
            $table->char('currency', 3)->default('XOF');
            $table->char('country', 2)->default('BJ');
            $table->string('status')->default('pending'); // pending, succeeded, failed, refunded
            $table->string('provider');
            $table->string('provider_reference')->nullable();
            $table->string('provider_status')->nullable(); // statut exact de l'agrégateur
            $table->string('method')->nullable(); // moyen de paiement, lu chez l'agrégateur
            $table->string('failure_reason')->nullable();
            $table->string('idempotency_key');
            $table->text('checkout_url')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('refund_requested_at')->nullable();
            $table->foreignId('refund_requested_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('refund_reason')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            // Double clic : la même clé, pour le même joueur, ne crée qu'un paiement.
            $table->unique(['player_id', 'idempotency_key']);
            // Une transaction de l'agrégateur ne paie qu'une fois.
            $table->unique(['provider', 'provider_reference']);
            $table->index(['status', 'created_at']);
        });

        // Délai après lequel un paiement en attente est revérifié puis abandonné : créé ici, pas par le seeder.
        DB::table('settings')->insertOrIgnore([
            'key' => 'payments.pending_minutes', 'value' => json_encode(30), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::forget('settings'); // clé de App\Services\Settings
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        // Le réglage reste : sans table, rien ne le lit.
    }
};
