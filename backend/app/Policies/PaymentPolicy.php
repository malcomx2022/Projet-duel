<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use App\Models\Payment;

/**
 * Les trois gestes du module « Paiements ». Le commercial lit sans agir ; le support vérifie et propose ;
 * seul l'administrateur rembourse (docs/contexte-projet.md, « Rôles »).
 */
class PaymentPolicy
{
    /** Interroger l'agrégateur : utile tant que le paiement peut encore changer (en attente, ou abandonné puis payé). */
    public function verify(AdminUser $user, Payment $payment): bool
    {
        return $this->handles($user) && in_array($payment->status, [Payment::PENDING, Payment::FAILED], true);
    }

    /** Proposer un remboursement : une fois par paiement réussi. */
    public function requestRefund(AdminUser $user, Payment $payment): bool
    {
        return $this->handles($user) && $payment->status === Payment::SUCCEEDED && $payment->refund_requested_at === null;
    }

    public function refund(AdminUser $user, Payment $payment): bool
    {
        return $user->role === AdminRole::Admin && $payment->status === Payment::SUCCEEDED;
    }

    private function handles(AdminUser $user): bool
    {
        return in_array($user->role, [AdminRole::Admin, AdminRole::Support], true);
    }
}
