<?php

namespace App\Services;

use App\Payments\PaymentGateway;
use App\Payments\TransactionNotFound;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Module « Intégrations » : services tiers, leur mode et leur dernier test. Les clés restent dans l'environnement
 * du serveur ; rien ici ne les affiche. Le résultat d'un test est gardé en cache (il ne vaut que pour ce serveur).
 * États : ok (connecté), error, untested (configuré, jamais testé), off (non configuré).
 */
class Integrations
{
    public const KEYS = ['payments', 'sms', 'analytics', 'storage', 'mail'];

    /** @return list<array{key: string, mode: ?string, state: string, tested_at: ?string}> */
    public function rows(): array
    {
        return array_map(function (string $key): array {
            $last = rescue(fn () => Cache::get("integrations:{$key}"), null, false);

            return [
                'key' => $key,
                'mode' => $this->mode($key),
                'state' => ! $this->configured($key) ? 'off' : ($last ? ($last['ok'] ? 'ok' : 'error') : 'untested'),
                'tested_at' => $last['at'] ?? null,
            ];
        }, self::KEYS);
    }

    /** Teste la connexion, garde le résultat et l'écrit au journal. Vrai si le service répond. */
    public function test(string $key): bool
    {
        abort_unless(in_array($key, self::KEYS, true), 404);

        try {
            $ok = $this->configured($key) && $this->probe($key);
        } catch (Throwable) {
            $ok = false;
        }

        Cache::forever("integrations:{$key}", ['ok' => $ok, 'at' => now()->toIso8601String()]);
        Audit::record('integration.tested', null, null, ['service' => $key, 'ok' => $ok]);

        return $ok;
    }

    private function configured(string $key): bool
    {
        return match ($key) {
            'payments' => config('payments.driver') === 'fedapay' && filled(config('payments.fedapay.secret_key')),
            'sms' => config('sms.driver') !== 'log',
            'analytics' => filled(config('services.posthog.key')),
            'storage' => true,
            'mail' => ! in_array(config('mail.default'), ['log', 'array'], true),
        };
    }

    /** test : bac à sable, simulation ou journal ; production : le vrai service. Nul quand le mot n'a pas de sens. */
    private function mode(string $key): ?string
    {
        return match ($key) {
            'payments' => config('payments.driver') === 'fedapay' && config('payments.fedapay.environment') === 'live' ? 'production' : 'test',
            'sms', 'mail' => $this->configured($key) ? 'production' : 'test',
            default => null,
        };
    }

    /** Un appel qui ne coûte rien et ne crée rien chez le fournisseur. */
    private function probe(string $key): bool
    {
        return match ($key) {
            // Une transaction qui n'existe pas : FedaPay répond 404 si la clé est bonne, 401 sinon.
            'payments' => rescue(function () {
                app(PaymentGateway::class)->fetch('0');

                return true;
            }, fn (Throwable $e) => $e instanceof TransactionNotFound, false),
            'sms' => $this->sms(),
            // La clé de projet PostHog est publique et ne se vérifie pas : on vérifie que son serveur répond.
            'analytics' => Http::timeout(5)->get(rtrim((string) config('services.posthog.host'), '/').'/decide/?v=3')->status() < 500,
            'storage' => $this->storage(),
            'mail' => $this->mail(),
        };
    }

    private function sms(): bool
    {
        $http = Http::timeout(10)->connectTimeout(5);

        return match (config('sms.driver')) {
            'textbee' => $http->withHeaders(['x-api-key' => config('sms.textbee.api_key')])
                ->get(rtrim(config('sms.textbee.base_url'), '/').'/gateway/devices')->successful(),
            'twilio' => $http->withBasicAuth(config('sms.twilio.account_sid'), config('sms.twilio.auth_token'))
                ->get('https://api.twilio.com/2010-04-01/Accounts/'.config('sms.twilio.account_sid').'.json')->successful(),
            'infobip' => $http->withHeaders(['Authorization' => 'App '.config('sms.infobip.api_key')])
                ->get(rtrim(config('sms.infobip.base_url'), '/').'/account/1/balance')->successful(),
            default => false,
        };
    }

    /** Le disque des logos des sponsors : on écrit, relit et efface un fichier. */
    private function storage(): bool
    {
        $disk = Storage::disk('public');
        $file = 'integrations-test-'.Str::random(8).'.txt';

        try {
            return $disk->put($file, 'ok') && $disk->get($file) === 'ok';
        } finally {
            $disk->delete($file);
        }
    }

    /** SMTP : le serveur d'envoi accepte une connexion. Les autres pilotes n'ont pas d'essai sans envoi. */
    private function mail(): bool
    {
        $mailer = config('mail.mailers.'.config('mail.default'));
        if (($mailer['transport'] ?? null) !== 'smtp') {
            return false;
        }

        $socket = @fsockopen((string) $mailer['host'], (int) $mailer['port'], timeout: 5);
        if ($socket) {
            fclose($socket);
        }

        return (bool) $socket;
    }
}
