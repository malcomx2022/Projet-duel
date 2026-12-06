<?php

namespace App\Services;

use App\Jobs\SendVerificationCode;
use App\Models\Player;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Vérification du téléphone d'un joueur, en deux temps : un code à six chiffres part par SMS, le joueur le saisit.
 * Un numéro vérifié appartient à un seul compte. Vérifier un numéro déjà rattaché à un autre compte reconnecte
 * à ce compte : c'est ainsi qu'un joueur invité, sans mot de passe, retrouve le sien sur un nouvel appareil.
 */
class PhoneVerification
{
    /** Durée de vie d'un code, en minutes. */
    public const MINUTES = 10;

    /** Essais permis sur un code. Au-delà, il faut en redemander un. */
    public const ATTEMPTS = 5;

    private const DAY = 86400;

    public function __construct(private Settings $settings) {}

    /**
     * Envoie un code au numéro donné. Chaque SMS coûte : quatre plafonds par jour, lus dans les réglages.
     *
     * @return string Le numéro au format international
     *
     * @throws ValidationException Le numéro n'est pas valide
     * @throws ConflictHttpException Le joueur a déjà vérifié ce numéro
     * @throws TooManyRequestsHttpException Un plafond est atteint
     */
    public function request(Player $player, string $rawPhone, ?string $ip): string
    {
        $phone = PhoneNumber::normalize($rawPhone, $player->country)
            ?? throw ValidationException::withMessages(['phone' => __('errors.phone_invalid')]);

        if ($player->phone === $phone && $player->phone_verified_at !== null) {
            throw new ConflictHttpException;
        }

        $this->throttle($phone, $player, $ip);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($player, $phone, $code) {
            // Un seul code vivant par joueur : en redemander un annule le précédent.
            DB::table('phone_verifications')->where('player_id', $player->id)->whereNull('verified_at')->delete();
            DB::table('phone_verifications')->insert([
                'player_id' => $player->id, 'phone' => $phone, 'code_hash' => $this->hash($code),
                'expires_at' => now()->addMinutes(self::MINUTES), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        SendVerificationCode::dispatch($phone, $code, $player->locale);

        return $phone;
    }

    /**
     * Vérifie le code saisi.
     *
     * @return array{player: Player, token: ?string, recovered: bool} Le joueur à utiliser désormais ; un jeton
     *                                                                neuf quand il vient de retrouver son ancien compte
     *
     * @throws ValidationException Code faux, expiré, épuisé, ou aucune demande en cours
     * @throws AccessDeniedHttpException Le compte à retrouver est suspendu
     * @throws ConflictHttpException Le numéro est celui d'un autre compte, et le joueur a déjà son numéro vérifié
     */
    public function confirm(Player $player, string $code): array
    {
        // Un code faux se compte dans la transaction, qui doit donc aboutir : le refus se lève après elle.
        return DB::transaction(function () use ($player, $code): ?array {
            $pending = DB::table('phone_verifications')
                ->where('player_id', $player->id)->whereNull('verified_at')
                ->latest('id')->lockForUpdate()->first();

            if ($pending === null || now()->greaterThan($pending->expires_at) || $pending->attempts >= self::ATTEMPTS) {
                throw ValidationException::withMessages(['code' => __('errors.code_expired')]);
            }

            if (! hash_equals($pending->code_hash, $this->hash($code))) {
                DB::table('phone_verifications')->where('id', $pending->id)->increment('attempts');

                return null;
            }

            DB::table('phone_verifications')->where('id', $pending->id)->update(['verified_at' => now(), 'updated_at' => now()]);

            // Deux comptes qui confirment le même numéro au même instant passent l'un après l'autre : sans ce
            // verrou, aucun ne voit l'autre comme propriétaire et le second bute sur l'index unique (erreur 500).
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["phone:{$pending->phone}"]);

            $owner = Player::where('phone', $pending->phone)->whereNotNull('phone_verified_at')->whereKeyNot($player->id)->lockForUpdate()->first();

            if ($owner === null) {
                $player->forceFill(['phone' => $pending->phone, 'phone_verified_at' => now()])->save();

                return ['player' => $player, 'token' => null, 'recovered' => false];
            }

            // Seul un compte invité (sans numéro vérifié) s'efface pour retrouver l'ancien (docs/plans/lot-4.md,
            // constat 4) : un compte vérifié a son propre historique, il n'est jamais supprimé ici. Rien n'est écrit.
            if ($player->phone_verified_at !== null) {
                throw new ConflictHttpException;
            }

            // Le numéro est celui d'un autre compte : le joueur le retrouve. Un compte suspendu reste fermé.
            if ($owner->status === 'suspended') {
                throw new AccessDeniedHttpException;
            }

            // Le compte invité créé sur ce nouvel appareil est abandonné.
            $player->tokens()->delete();
            $player->delete();

            // Les anciens appareils du compte retrouvé sont déconnectés : un téléphone perdu ou volé n'y entre plus.
            $owner->tokens()->delete();

            return ['player' => $owner, 'token' => $owner->createToken('game')->plainTextToken, 'recovered' => true];
        }) ?? throw ValidationException::withMessages(['code' => __('errors.code_invalid')]);
    }

    /** Applique les quatre plafonds quotidiens. Le plafond global atteint, l'équipe est alertée. */
    private function throttle(string $phone, Player $player, ?string $ip): void
    {
        $limits = [
            'sms:global' => $this->settings->int('sms.global_per_day'),
            "sms:phone:{$phone}" => $this->settings->int('sms.per_phone_per_day'),
            "sms:player:{$player->id}" => $this->settings->int('sms.per_player_per_day'),
            'sms:ip:'.($ip ?? 'inconnue') => $this->settings->int('sms.per_ip_per_day'),
        ];

        // Contrôler puis compter se fait sous verrou : sans lui, une rafale de demandes simultanées passerait
        // toutes le contrôle avant le premier comptage, et chaque SMS en trop se paie.
        // ponytail: un seul verrou pour tout le jeu ; la section dure quelques millisecondes et le plafond
        // global est de 2 000 par jour. Un verrou par numéro si le volume le demande un jour.
        try {
            Cache::lock('sms:plafonds', 5)->block(2, function () use ($limits) {
                foreach ($limits as $key => $max) {
                    if (RateLimiter::tooManyAttempts($key, $max)) {
                        if ($key === 'sms:global') {
                            Log::alert('Plafond quotidien de SMS atteint : plus aucun code ne part.', ['plafond' => $max]);
                        }

                        throw new TooManyRequestsHttpException(RateLimiter::availableIn($key));
                    }
                }

                // Tous les plafonds passent : la demande compte pour chacun.
                foreach (array_keys($limits) as $key) {
                    RateLimiter::hit($key, self::DAY);
                }
            });
        } catch (LockTimeoutException) {
            // Trop de demandes en même temps : on refuse plutôt que d'envoyer sans avoir compté.
            throw new TooManyRequestsHttpException(1);
        }
    }

    /** Empreinte du code, liée à la clé de l'application : le code en clair n'est jamais écrit en base. */
    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
