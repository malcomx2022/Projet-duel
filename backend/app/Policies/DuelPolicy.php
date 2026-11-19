<?php

namespace App\Policies;

use App\Models\AdminUser;
use App\Models\Duel;
use App\Models\Player;

class DuelPolicy
{
    /**
     * Administration, module « Duels et anti-triche » : annuler ou classer normal un duel suspect,
     * c'est-à-dire fini et porteur d'une alerte en attente. Ouvert au support et à l'administrateur.
     */
    public function review(AdminUser $user, Duel $duel): bool
    {
        return $user->role->allows('duels')
            && $duel->state === 'finished'
            && $duel->flags()->where('decision', 'pending')->exists();
    }

    /** Recevoir une question et y répondre : réservé aux joueurs présents dans ce duel. */
    public function play(Player $player, Duel $duel): bool
    {
        return in_array($player->id, $duel->livePlayerIds(), true);
    }
}
