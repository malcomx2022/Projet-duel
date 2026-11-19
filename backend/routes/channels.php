<?php

use App\Models\Duel;
use App\Models\Player;
use Illuminate\Support\Facades\Broadcast;

// Canal privé d'un duel : ouvert aux seuls joueurs présents dans ce duel (mêmes droits que pour y répondre).
// L'auteur d'une partie enregistrée n'y entre pas. Autorisation par POST /api/v1/broadcasting/auth.
Broadcast::channel('duel.{duel}', fn (Player $player, Duel $duel) => $player->can('play', $duel));
