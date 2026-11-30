<?php

use App\Models\AuditLog;
use App\Models\Creator;
use App\Models\Player;
use App\Models\Trail;
use App\Models\TrailPurchase;
use App\Models\TrailStep;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

// Lot 6, groupe A : les tables et les modèles des parcours, sur lesquels les groupes B à F s'appuient.

const TRAIL_TABLES = ['creators', 'trails', 'trail_translations', 'trail_steps', 'trail_step_translations', 'trail_purchases'];

it('crée les tables des parcours et la colonne de l\'offre', function () {
    foreach (TRAIL_TABLES as $table) {
        expect(Schema::hasTable($table))->toBeTrue("table {$table} absente");
    }

    expect(Schema::hasColumn('players', 'trail_offer_shown_on'))->toBeTrue();
});

it('défait et refait la migration', function () {
    $migration = require database_path('migrations/2026_11_29_000000_create_trails_tables.php');

    $migration->down();
    foreach (TRAIL_TABLES as $table) {
        expect(Schema::hasTable($table))->toBeFalse("table {$table} encore là");
    }
    expect(Schema::hasColumn('players', 'trail_offer_shown_on'))->toBeFalse();

    $migration->up();
    expect(Schema::hasTable('trail_purchases'))->toBeTrue();
});

it('crée un parcours en brouillon, au Bénin, avec son nom français', function () {
    $trail = Trail::factory()->create()->refresh();

    expect($trail->status)->toBe(Trail::DRAFT)
        ->and($trail->country)->toBe('BJ')
        ->and($trail->creator_share_percent)->toBe(0)
        ->and($trail->fr->name)->toBe('Parcours de test')
        ->and($trail->onSite())->toBeTrue()
        ->and(Trail::factory()->create(['type' => 'remote'])->onSite())->toBeFalse();
});

it('ne vend que trois des cinq types', function () {
    expect(Trail::TYPES)->toHaveCount(5)
        ->and(Trail::SELLABLE_TYPES)->toBe(['self_guided', 'remote', 'remote_kids']);
});

it('refuse deux étapes à la même position, et rend les étapes dans l\'ordre', function () {
    $trail = Trail::factory()->create();
    TrailStep::factory()->create(['trail_id' => $trail->id, 'position' => 2]);
    TrailStep::factory()->create(['trail_id' => $trail->id, 'position' => 1]);

    expect($trail->steps->pluck('position')->all())->toBe([1, 2])
        ->and(fn () => TrailStep::factory()->create(['trail_id' => $trail->id, 'position' => 2]))
        ->toThrow(QueryException::class);
});

it('ne laisse sortir ni le code QR, ni la réponse, ni les coordonnées de reversement', function () {
    $step = TrailStep::factory()->create();
    $creator = Creator::factory()->create(['payout_contact' => 'MoMo 97000000']);

    expect($step->toArray())->not->toHaveKeys(['qr_code', 'answer'])
        ->and($creator->toArray())->not->toHaveKey('payout_contact');
});

it('écrit au journal les secrets masqués', function () {
    $step = TrailStep::factory()->create();
    $step->update(['qr_code' => 'CODE-2', 'answer' => 'autre']);
    Creator::factory()->create(['payout_contact' => 'MoMo 97000000']);

    $logs = AuditLog::whereIn('subject_type', ['trail_step', 'creator'])->orderBy('id')->get();

    expect($logs->pluck('action')->all())->toBe(['trail_step.created', 'trail_step.updated', 'creator.created'])
        ->and($logs[1]->after)->toMatchArray(['qr_code' => '***', 'answer' => '***'])
        ->and($logs->toJson())->not->toContain('CODE-1')->not->toContain('CODE-2')->not->toContain('97000000');
});

it('crée un achat en attente, pour soi, lié à son paiement', function () {
    $purchase = TrailPurchase::factory()->create()->refresh();

    expect($purchase->status)->toBe(TrailPurchase::PENDING)
        ->and($purchase->steps_done)->toBe(0)
        ->and(strlen($purchase->id))->toBe(26)
        ->and($purchase->isGift())->toBeFalse()
        ->and($purchase->payment->product)->toBe("trail:{$purchase->trail_id}")
        ->and($purchase->payment->player_id)->toBe($purchase->buyer_id);
});

it('distingue l\'acheteur du bénéficiaire d\'un cadeau', function () {
    $purchase = TrailPurchase::factory()->create(['beneficiary_id' => Player::factory()]);

    expect($purchase->isGift())->toBeTrue()
        ->and($purchase->beneficiary->id)->not->toBe($purchase->buyer->id);
});

it('refuse deux achats pour le même paiement', function () {
    $purchase = TrailPurchase::factory()->create();

    expect(fn () => TrailPurchase::factory()->create(['payment_id' => $purchase->payment_id]))
        ->toThrow(QueryException::class);
});

it('refuse qu\'un joueur possède deux fois le même parcours, mais laisse plusieurs achats en attente', function () {
    $first = TrailPurchase::factory()->create();
    $second = TrailPurchase::factory()->create(['trail_id' => $first->trail_id, 'buyer_id' => $first->buyer_id]);

    $first->forceFill(['status' => TrailPurchase::COMPLETED])->save();

    expect(fn () => $second->forceFill(['status' => TrailPurchase::ACTIVE])->save())->toThrow(QueryException::class);
});

it('garde l\'achat quand le parcours ou le joueur est supprimé', function () {
    $purchase = TrailPurchase::factory()->create();
    $purchase->trail->delete(); // suppressions douces
    Player::find($purchase->buyer_id)->delete();

    expect($purchase->refresh()->trail)->not->toBeNull()
        ->and($purchase->buyer)->not->toBeNull();
});

it('écrit au journal la création et le changement de statut d\'un achat', function () {
    $purchase = TrailPurchase::factory()->create();
    $purchase->forceFill(['status' => TrailPurchase::ACTIVE, 'activated_at' => now()])->save();

    expect(AuditLog::where('subject_type', 'trail_purchase')->orderBy('id')->pluck('action')->all())
        ->toBe(['trail_purchase.created', 'trail_purchase.updated']);
});
