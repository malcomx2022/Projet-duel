<?php

namespace App\Services;

use App\Models\Player;

/**
 * Actions de l'administration sur un joueur. Son pseudo, sa ville et son niveau ne s'y modifient pas :
 * le niveau ne change que par les duels (le serveur fait foi), le reste par le joueur lui-même.
 */
class Players
{
    public function __construct(private Leaderboards $leaderboards) {}

    /**
     * Le joueur ne joue plus, sort des classements, et ses parties enregistrées ne sont plus servies (Matchmaker).
     * Ses jetons sont révoqués : il est déconnecté de tous ses appareils. Joueur invité sans mot de passe,
     * il ne pourra donc pas retrouver ce compte, même réactivé (décision du 19 novembre 2026, plan du lot 3).
     */
    public function suspend(Player $player): void
    {
        $this->setStatus($player, 'suspended');
        $player->tokens()->delete();
    }

    /** Le joueur revient dans les classements et ses parties sont de nouveau servies. */
    public function reactivate(Player $player): void
    {
        $this->setStatus($player, 'active');
    }

    /** Compte de l'équipe : ses parties servent d'adversaire, mais il sort des classements et des lots. */
    public function setStaff(Player $player, bool $staff): void
    {
        if ($player->is_staff === $staff) {
            return;
        }

        $player->forceFill(['is_staff' => $staff])->save();
        $this->leaderboards->rebuild();

        Audit::record('player.staff_changed', $player, ['is_staff' => ! $staff], ['nickname' => $player->nickname, 'is_staff' => $staff]);
    }

    private function setStatus(Player $player, string $status): void
    {
        if ($player->status === $status) {
            return;
        }

        $before = $player->status;
        $player->forceFill(['status' => $status])->save();
        $this->leaderboards->rebuild();

        Audit::record("player.{$status}", $player, ['status' => $before], ['nickname' => $player->nickname, 'status' => $status]);
    }
}
