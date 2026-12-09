<?php

namespace App\Providers;

use App\Models\AdminUser;
use App\Models\ApiEndpointSetting;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\CheatFlag;
use App\Models\Coupon;
use App\Models\CouponTranslation;
use App\Models\Creator;
use App\Models\Duel;
use App\Models\Merchant;
use App\Models\NotificationCampaign;
use App\Models\Payment;
use App\Models\Player;
use App\Models\PlayerToken;
use App\Models\Question;
use App\Models\QuestionReport;
use App\Models\QuestionTranslation;
use App\Models\Reward;
use App\Models\Season;
use App\Models\Setting;
use App\Models\Sponsor;
use App\Models\Tournament;
use App\Models\Trail;
use App\Models\TrailPurchase;
use App\Models\TrailStep;
use App\Models\TrailStepTranslation;
use App\Models\TrailTranslation;
use App\Models\Webhook;
use App\Payments\FakeGateway;
use App\Payments\FedaPayGateway;
use App\Payments\PaymentGateway;
use App\Push\PushSender;
use App\Push\WebPushSender;
use App\Services\Settings;
use App\Sms\InfobipSmsSender;
use App\Sms\LogSmsSender;
use App\Sms\SmsSender;
use App\Sms\TextbeeSmsSender;
use App\Sms\TwilioSmsSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Une seule instance par requête ou par tâche : elle garde sa lecture des réglages (voir Settings::all).
        $this->app->scoped(Settings::class);

        // Envoi des SMS : le fournisseur se choisit par SMS_DRIVER (config/sms.php).
        $this->app->bind(SmsSender::class, fn () => match (config('sms.driver')) {
            'log' => new LogSmsSender,
            'textbee' => new TextbeeSmsSender((string) config('sms.textbee.base_url'), (string) config('sms.textbee.api_key'), (string) config('sms.textbee.device_id')),
            'twilio' => new TwilioSmsSender((string) config('sms.twilio.account_sid'), (string) config('sms.twilio.auth_token'), (string) config('sms.twilio.from')),
            'infobip' => new InfobipSmsSender((string) config('sms.infobip.base_url'), (string) config('sms.infobip.api_key'), (string) config('sms.infobip.from')),
            default => throw new LogicException('Pilote SMS inconnu : '.config('sms.driver')),
        });

        // Notification du navigateur : Web Push, avec les clés VAPID de l'environnement (config/push.php).
        // Les tests lient à la place une liste en mémoire.
        $this->app->bind(PushSender::class, WebPushSender::class);

        // Agrégateur de paiement : simulé par défaut, FedaPay par PAYMENT_DRIVER (config/payments.php).
        $this->app->bind(PaymentGateway::class, fn () => match (config('payments.driver')) {
            'fake' => new FakeGateway,
            'fedapay' => new FedaPayGateway(
                (string) config('payments.fedapay.secret_key'),
                (string) config('payments.fedapay.webhook_secret'),
                (string) config('payments.fedapay.environment'),
            ),
            default => throw new LogicException('Agrégateur de paiement inconnu : '.config('payments.driver')),
        });
    }

    public function boot(): void
    {
        // « 8 420 » et non « 8,420 » : Number::format écrit en anglais si on ne lui donne pas la langue.
        Number::useLocale(config('app.locale'));

        // Jeton qui n'écrit pas en base à chaque requête (voir PlayerToken).
        Sanctum::usePersonalAccessTokenModel(PlayerToken::class);

        // Noms courts et stables dans les colonnes *_type (jetons, journal d'audit)
        Relation::enforceMorphMap([
            'player' => Player::class,
            'admin_user' => AdminUser::class,
            'setting' => Setting::class,
            'audit_log' => AuditLog::class,
            'duel' => Duel::class,
            'cheat_flag' => CheatFlag::class,
            'question' => Question::class,
            'question_translation' => QuestionTranslation::class,
            'question_report' => QuestionReport::class,
            'season' => Season::class,
            'sponsor' => Sponsor::class,
            'reward' => Reward::class,
            'payment' => Payment::class,
            'creator' => Creator::class,
            'trail' => Trail::class,
            'trail_translation' => TrailTranslation::class,
            'trail_step' => TrailStep::class,
            'trail_step_translation' => TrailStepTranslation::class,
            'trail_purchase' => TrailPurchase::class,
            'api_key' => ApiKey::class,
            'api_endpoint_setting' => ApiEndpointSetting::class,
            'webhook' => Webhook::class,
            'merchant' => Merchant::class,
            'coupon' => Coupon::class,
            'coupon_translation' => CouponTranslation::class,
            'tournament' => Tournament::class,
            'notification_campaign' => NotificationCampaign::class,
        ]);

        // Par joueur et par jour : sans plafond, quelques comptes feraient repasser toute la banque « À valider ».
        RateLimiter::for('question-reports', fn (Request $request) => Limit::perDay(config('duel.reports_per_day'))->by($request->user()?->getKey() ?: $request->ip()));

        // Limite générale du jeu, par joueur et non par adresse : les opérateurs mobiles font sortir
        // beaucoup de joueurs par la même adresse. Un duel suivi normalement fait une cinquantaine de requêtes par minute.
        RateLimiter::for('game', fn (Request $request) => Limit::perMinute(config('duel.requests_per_minute'))->by($request->user()?->getKey() ?: $request->ip()));

        // Dix essais par minute et par achat : le code d'une étape ne se devine pas à la chaîne.
        RateLimiter::for('trail-steps', fn (Request $request) => Limit::perMinute(10)->by('trail-steps:'.$request->user()?->getKey().':'.$request->route('purchase')));

        RateLimiter::for('player-creation', fn (Request $request) => Limit::perHour(config('duel.player_creation_per_hour'))->by($request->ip()));
    }
}
