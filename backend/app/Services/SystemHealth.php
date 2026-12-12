<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Throwable;

/**
 * Lignes du module « État du système » : ce qui se lit directement depuis l'application (constat 9 du
 * plan du lot 4). Les mesures fines (temps de réponse, disque) relèvent de la surveillance du serveur.
 * États : ok, degraded, down, off.
 */
class SystemHealth
{
    /** @return list<array{key: string, service: string, state: string, measure: string}> */
    public function rows(): array
    {
        return [
            $this->row('api', 'ok', 'api', ['laravel' => app()->version(), 'php' => PHP_VERSION]),
            $this->reverb(),
            $this->database(),
            $this->queue(),
            $this->payments(), // l'agrégateur avant la sauvegarde, comme la démo
            $this->backup(),
        ];
    }

    /** @return array{name: string, size: int, at: Carbon}|null La dernière sauvegarde complète du disque */
    public function lastBackup(): ?array
    {
        $disk = Storage::disk('backups');
        $name = collect($disk->files())->filter(fn (string $file) => str_ends_with($file, '.dump'))->sort()->last();

        return $name ? [
            'name' => $name,
            'size' => $disk->size($name),
            'at' => Carbon::createFromTimestamp($disk->lastModified($name)),
        ] : null;
    }

    private function reverb(): array
    {
        $options = config('broadcasting.connections.reverb.options', []);

        if (config('broadcasting.default') !== 'reverb' || blank($options['host'] ?? null)) {
            return $this->row('reverb', 'off', 'reverb_off');
        }

        $socket = @fsockopen($options['host'], (int) ($options['port'] ?? 8080), timeout: 1);
        if ($socket) {
            fclose($socket);
        }

        return $this->row('reverb', $socket ? 'ok' : 'down', $socket ? 'reverb_ok' : 'unreachable');
    }

    private function database(): array
    {
        try {
            $size = DB::selectOne('select pg_database_size(current_database()) as size')->size;

            return $this->row('database', 'ok', 'database', ['size' => $this->size((int) $size)]);
        } catch (Throwable) {
            return $this->row('database', 'down', 'unreachable');
        }
    }

    private function queue(): array
    {
        try {
            Cache::put('system-health', 'ok', 10);
            throw_unless(Cache::get('system-health') === 'ok');

            // Revue fonctionnelle du 12 décembre : les campagnes ont leur propre file (SendCampaignNotification).
            $pending = Queue::size() + Queue::size('campaigns');
            $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
        } catch (Throwable) {
            return $this->row('queue', 'down', 'unreachable');
        }

        return $this->row(
            'queue',
            $failed > 0 || $pending > config('backup.queue_warning') ? 'degraded' : 'ok',
            'queue',
            ['pending' => Number::format($pending), 'failed' => Number::format($failed)],
        );
    }

    private function backup(): array
    {
        try {
            $last = $this->lastBackup();
        } catch (Throwable) {
            return $this->row('backup', 'down', 'unreachable');
        }

        if (! $last) {
            return $this->row('backup', 'down', 'backup_none');
        }

        $offsiteName = config('backup.offsite_disk');
        $offsite = match (true) {
            blank($offsiteName) => 'none',
            rescue(fn () => Storage::disk($offsiteName)->exists($last['name']), false, false) => 'done',
            default => 'missing',
        };

        return $this->row(
            'backup',
            $offsite !== 'done' || $last['at']->lt(now()->subHours(config('backup.stale_hours'))) ? 'degraded' : 'ok',
            'backup',
            [
                'date' => $last['at']->timezone(config('duel.timezone'))->format('d/m/Y H:i'),
                'size' => $this->size($last['size']),
                'days' => config('backup.keep_days'),
                'offsite' => __("admin.system.offsite.{$offsite}"),
            ],
        );
    }

    /**
     * Agrégateur de paiement : ce que le serveur sait sans l'appeler (aucune requête vers FedaPay à l'affichage).
     * La date est celle du dernier webhook bien signé, notée par PaymentWebhookController.
     */
    private function payments(): array
    {
        if (config('payments.driver') !== 'fedapay') {
            return $this->row('payments', 'off', 'payments_fake');
        }
        if (blank(config('payments.fedapay.secret_key')) || blank(config('payments.fedapay.webhook_secret'))) {
            return $this->row('payments', 'down', 'payments_unconfigured');
        }

        $last = rescue(fn () => Cache::get('payments:last_webhook_at'), null, false);

        return $this->row('payments', 'ok', 'payments', [
            'mode' => __('admin.system.payment_modes.'.config('payments.fedapay.environment')),
            'webhook' => $last
                ? __('admin.system.webhook.last', ['date' => Carbon::parse($last)->timezone(config('duel.timezone'))->format('d/m/Y H:i')])
                : __('admin.system.webhook.none'),
        ]);
    }

    /** Number::fileSize écrit « KB » : l'interface est en français. */
    private function size(int $bytes): string
    {
        return str_replace(['KB', 'MB', 'GB', 'TB', ' B'], ['Ko', 'Mo', 'Go', 'To', ' o'], Number::fileSize($bytes));
    }

    /** @param array<string, mixed> $values */
    private function row(string $key, string $state, string $measure, array $values = []): array
    {
        return [
            'key' => $key,
            'service' => __("admin.system.services.{$key}"),
            'state' => $state,
            'measure' => __("admin.system.measures.{$measure}", $values),
        ];
    }
}
