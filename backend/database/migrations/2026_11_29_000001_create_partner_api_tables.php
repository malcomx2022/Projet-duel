<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lot 7 : API partenaires (voir docs/plans/lot-7.md, « Modèle de données »).
 * Ajout seulement ; aucune table existante n'est touchée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('client')->default('partner'); // partner, sponsor, internal
            $table->string('prefix', 16)->unique(); // seule partie de la clé qui reste lisible
            $table->char('key_hash', 64); // SHA-256 de la clé complète : la clé n'est jamais stockée
            $table->json('scopes');
            $table->unsignedInteger('quota_per_minute')->default(60);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('api_endpoint_settings', function (Blueprint $table) {
            $table->id();
            $table->string('method', 10);
            $table->string('path');
            $table->string('description')->nullable();
            $table->string('auth')->default('none'); // none, player, api_key, signature
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('limit_per_minute')->nullable(); // nul : pas de limite réglée
            $table->timestamps();
            $table->unique(['method', 'path']);
        });

        Schema::create('webhooks', function (Blueprint $table) {
            $table->id();
            $table->text('url');
            $table->json('events');
            $table->text('secret'); // chiffré : il doit pouvoir signer chaque envoi
            $table->boolean('enabled')->default(true);
            // Nul : créé par l'équipe. Sinon, déclaré par ce partenaire.
            $table->foreignId('api_key_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('last_delivery_at')->nullable();
            $table->string('disabled_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('webhook_id')->constrained()->cascadeOnDelete();
            $table->string('event');
            $table->json('payload');
            $table->unsignedTinyInteger('attempt')->default(0); // tentatives déjà faites
            $table->unsignedSmallInteger('status_code')->nullable(); // dernier code reçu ; nul : pas de réponse
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable(); // nul : livré ou abandonné
            $table->timestamps();

            $table->index(['webhook_id', 'created_at']);
            $table->index('created_at'); // purge après 90 jours
        });

        Schema::create('api_request_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_key_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 10);
            $table->string('path');
            $table->unsignedSmallInteger('status_code');
            $table->unsignedInteger('duration_ms');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->index(); // purge après 90 jours

            $table->index(['api_key_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['api_request_logs', 'webhook_deliveries', 'webhooks', 'api_endpoint_settings', 'api_keys'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
