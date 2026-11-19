<?php

namespace App\Services;

use App\Models\Sponsor;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Statuts d'un sponsor : Prospect → Signé → Payé. Le sponsor règle par virement : « payé » constate
 * un encaissement, il ne déclenche aucun paiement. Qui a le droit de faire quoi est dans SponsorPolicy.
 */
class Sponsors
{
    /** @throws DomainException Le sponsor n'est plus un prospect */
    public function sign(Sponsor $sponsor): void
    {
        $this->move($sponsor, 'prospect', 'signed');
    }

    /** @throws DomainException Le sponsor n'est pas au statut Signé */
    public function markPaid(Sponsor $sponsor): void
    {
        $this->move($sponsor, 'signed', 'paid');
    }

    /** Change le statut après l'avoir relu sous verrou : le bouton a pu être affiché avant qu'un autre membre n'agisse. */
    private function move(Sponsor $sponsor, string $from, string $to): void
    {
        DB::transaction(function () use ($sponsor, $from, $to) {
            if (Sponsor::whereKey($sponsor->id)->lockForUpdate()->value('status') !== $from) {
                throw new DomainException(__('admin.sponsors.stale'));
            }

            $sponsor->update(['status' => $to]); // tracé par le trait Auditable
        });
    }
}
