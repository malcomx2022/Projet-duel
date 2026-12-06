<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Payments\GatewayUnavailable;
use App\Services\Payments;
use App\Services\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Abandonne les paiements restés en attente plus longtemps que le réglage payments.pending_minutes, après une
 * dernière lecture chez l'agrégateur. Lancée toutes les cinq minutes par le planificateur. Un paiement abandonné
 * que l'agrégateur approuve plus tard repasse à « réussi » par le webhook.
 */
class ExpirePendingPayments extends Command
{
    protected $signature = 'payments:expire';

    protected $description = 'Relit les paiements en attente depuis trop longtemps et abandonne ceux qui le sont encore.';

    public function handle(Payments $payments, Settings $settings): int
    {
        $before = now()->subMinutes((int) $settings->get('payments.pending_minutes', 30));
        $expired = 0;

        foreach (Payment::where('status', Payment::PENDING)->where('created_at', '<', $before)->lazyById() as $payment) {
            try {
                $expired += (int) ($payments->expire($payment)->status === Payment::FAILED);
            } catch (GatewayUnavailable $e) {
                // Agrégateur en panne : le paiement reste en attente, le prochain passage le reprendra.
                Log::warning('Paiement en attente non relu : agrégateur indisponible', ['payment' => $payment->id, 'error' => $e->getMessage()]);
            } catch (Throwable $e) {
                // Configuration fautive (clé absente…) : un paiement en échec n'arrête pas les suivants.
                Log::error('Paiement en attente non relu', ['payment' => $payment->id, 'error' => $e->getMessage()]);
            }
        }

        $this->info("Paiements abandonnés : {$expired}.");

        return self::SUCCESS;
    }
}
