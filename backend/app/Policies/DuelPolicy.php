<?php

namespace App\Policies;

use App\Models\Duel;
use App\Models\Player;

class DuelPolicy
{
    /** Recevoir une question et y répondre : réservé aux joueurs présents dans ce duel. */
    public function play(Player $player, Duel $duel): bool
    {
        return in_array($player->id, $duel->livePlayerIds(), true);
    }
}
