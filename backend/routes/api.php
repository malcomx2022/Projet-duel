<?php

use App\Http\Controllers\Api\V1\CardController;
use App\Http\Controllers\Api\V1\CouponController;
use App\Http\Controllers\Api\V1\DailyChallengeController;
use App\Http\Controllers\Api\V1\DuelController;
use App\Http\Controllers\Api\V1\DuelPlayController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\LeaderboardController;
use App\Http\Controllers\Api\V1\LegalController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PartnerController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\PhoneVerificationController;
use App\Http\Controllers\Api\V1\PlayerController;
use App\Http\Controllers\Api\V1\PushSubscriptionController;
use App\Http\Controllers\Api\V1\QrController;
use App\Http\Controllers\Api\V1\QuestionReportController;
use App\Http\Controllers\Api\V1\SmsWebhookController;
use App\Http\Controllers\Api\V1\TournamentController;
use App\Http\Controllers\Api\V1\TrailController;
use App\Http\Middleware\EnsurePlayerActive;
use Illuminate\Support\Facades\Route;

// « endpoint » : chaque route peut être coupée ou limitée depuis « Points d'accès » (sauf /health).
Route::prefix('v1')->middleware('endpoint')->group(function () {
    Route::get('/health', HealthController::class);
    Route::post('/players', [PlayerController::class, 'store'])->middleware('throttle:player-creation');
    // Confirmation de l'agrégateur de paiement : pas de jeton, la signature du webhook fait foi.
    Route::post('/webhooks/payments/{provider}', PaymentWebhookController::class)->middleware('throttle:300,1');
    // Échec d'un SMS chez textbee : pas de jeton, la signature du webhook fait foi.
    Route::post('/webhooks/sms/textbee', SmsWebhookController::class)->middleware('throttle:300,1');

    // Désabonnement des campagnes (lot 8) : pas de jeton de joueur, le jeton signé du lien reçu par SMS fait foi.
    Route::post('/notifications/unsubscribe', [NotificationController::class, 'unsubscribe'])->middleware('throttle:30,1,unsubscribe');
    // Règlement et données personnelles : lus avant l'inscription, donc sans jeton.
    Route::get('/legal/{document}', LegalController::class)->whereIn('document', LegalController::DOCUMENTS)->middleware('throttle:60,1,legal');

    // Le jeu : jeton d'un joueur non suspendu, et une limite générale de requêtes par joueur (AppServiceProvider).
    Route::middleware(['auth:sanctum', EnsurePlayerActive::class, 'throttle:game'])->group(function () {
        Route::get('/me', [MeController::class, 'show']);
        Route::patch('/me', [MeController::class, 'update']);
        Route::delete('/me', [MeController::class, 'destroy']);
        // Vérification du téléphone : les plafonds d'envoi sont dans PhoneVerification ; chaque route a sa propre limite
        // (sans elle, une rafale prendrait le verrou global des plafonds à chaque demande).
        Route::post('/players/verify-phone', [PhoneVerificationController::class, 'store'])->middleware('throttle:15,1,verify-phone');
        Route::post('/players/verify-phone/confirm', [PhoneVerificationController::class, 'confirm'])->middleware('throttle:20,1,verify-confirm');
        // Notification du navigateur (lot 8) : l'appareil s'abonne et se désabonne. L'adresse est dans le corps, pas dans l'URL.
        // Le troisième paramètre de « throttle » préfixe la clé du compteur : sans lui, toutes les routes
        // « throttle:N,1 » d'un même joueur partagent un seul compteur.
        Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:20,1,push-subscriptions');
        Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:20,1,push-subscriptions');
        Route::get('/cards', CardController::class);
        Route::get('/leaderboards/cities', [LeaderboardController::class, 'cities']);
        Route::get('/leaderboards/players', [LeaderboardController::class, 'players']);
        Route::post('/question-reports', QuestionReportController::class)->middleware('throttle:question-reports');
        Route::get('/daily-challenge', DailyChallengeController::class);
        Route::post('/duels', [DuelController::class, 'store']);
        Route::get('/duels/{duel}', [DuelController::class, 'show']);
        Route::get('/duels/{duel}/question', [DuelPlayController::class, 'question']);
        Route::post('/duels/{duel}/answers', [DuelPlayController::class, 'answer']);
        // Paiements (lot 5). La lecture reste ouverte quand les achats sont coupés : un paiement lancé doit pouvoir se suivre.
        Route::post('/payments', [PaymentController::class, 'store'])->middleware(['feature:purchases', 'throttle:10,1,payments']);
        Route::get('/payments/{payment}', [PaymentController::class, 'show']);
        // Commerçants (lot 8) : le joueur scanne le QR d'un commerce. Fermé tant qu'un administrateur ne l'ouvre pas
        // dans « Points d'accès » (App\Services\Endpoints::CLOSED_BY_DEFAULT).
        Route::post('/qr/{code}/scan', QrController::class)->where('code', '[A-Za-z0-9-]{1,32}')->middleware('throttle:20,1,qr-scan');
        // Coupon utilisé devant le commerçant : fermé par défaut lui aussi.
        Route::post('/coupons/{code}/redeem', CouponController::class)->where('code', '[A-Za-z0-9-]{1,32}')->middleware('throttle:10,1,coupon-redeem');
        // Tournois (lot 8) : inscription gratuite. La partie se lance par POST /duels avec « tournament ».
        Route::get('/tournaments', [TournamentController::class, 'index'])->middleware('feature:tournaments');
        Route::post('/tournaments/{tournament}/entries', [TournamentController::class, 'register'])
            ->whereNumber('tournament')->middleware('feature:tournaments');
        // Parcours (lot 6) : fermés tant que la fonctionnalité est coupée ; l'achat exige aussi les achats.
        Route::middleware('feature:trails')->group(function () {
            Route::get('/trails', [TrailController::class, 'index']);
            Route::get('/trails/{trail}', [TrailController::class, 'show'])->whereNumber('trail');
            Route::post('/trail-purchases/{purchase}/steps/{n}/complete', [TrailController::class, 'completeStep'])
                ->where('n', '[0-9]{1,4}')->middleware('throttle:trail-steps');
            Route::post('/trails/{trail}/purchases', [TrailController::class, 'purchase'])
                ->whereNumber('trail')->middleware(['feature:purchases', 'throttle:10,1,trail-purchases']);
        });
    });

    // API des partenaires (lot 7) : clé d'API au lieu du jeton d'un joueur, une portée par route.
    Route::prefix('partner')->group(function () {
        Route::get('/leaderboards/cities', [PartnerController::class, 'cities'])->middleware('partner:leaderboards:read');
        // Les parcours coupés dans le jeu ne se montrent pas non plus aux partenaires.
        Route::get('/trails', [PartnerController::class, 'trails'])->middleware(['partner:trails:read', 'feature:trails']);
        // Bilan figé d'un sponsor : seule la clé liée à ce sponsor le lit (api_keys.sponsor_id).
        Route::get('/reports/sponsors/{sponsor}', [PartnerController::class, 'sponsorReport'])
            ->where('sponsor', '[0-9]{1,9}')->middleware('partner:reports:read');
        Route::post('/webhooks', [PartnerController::class, 'storeWebhook'])->middleware('partner:webhooks:manage');
    });
});
