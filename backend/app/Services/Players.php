<?php

namespace App\Services;

use App\Models\Duel;
use App\Models\Player;
use Illuminate\Support\Facades\DB;

/**
 * Actions de l'administration sur un joueur. Son pseudo, sa ville et son niveau ne s'y modifient pas :
 * le niveau ne change que par les duels (le serveur fait foi), le reste par le joueur lui-même.
 */
class Players
{
    /** Pseudo d'un compte supprimé, là où un duel passé le montre encore à l'adversaire. */
    public const DELETED_NICKNAME = 'Ancien joueur';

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

    /**
     * Le joueur supprime son compte (droit à l'effacement). Ce qui le désigne s'efface : pseudo, numéro, empreinte
     * d'appareil, accord aux campagnes, jetons, abonnements aux notifications, codes de vérification. Restent, sans lui
     * être rattachés autrement que par un identifiant : ses duels (l'historique de l'adversaire), ses paiements
     * (comptabilité) et la ville de ses points passés. Le compte est marqué supprimé : il sort des classements et du jeu.
     */
    public function deleteAccount(Player $player): void
    {
        DB::transaction(function () use ($player) {
            $player->tokens()->delete();
            $player->pushSubscriptions()->delete();
            DB::table('phone_verifications')->where('player_id', $player->id)->delete();
            // Une recherche d'adversaire en cours ne doit plus trouver personne.
            Duel::where('player_a_id', $player->id)->where('state', 'searching')->update(['state' => 'cancelled']);

            $player->forceFill([
                'nickname' => self::DELETED_NICKNAME,
                'phone' => null,
                'phone_verified_at' => null,
                'device_hash' => null,
                'notifications_opt_in_at' => null,
            ])->save();
            $player->delete();

            // Sans pseudo ni appareil : la ligne prouve l'effacement sans rien garder de la personne.
            Audit::record('player.account_deleted', $player);
        });

        $this->leaderboards->rebuild();
    }

    /** Compte de l'équipe : ses parties servent d'adversaire, mais il sort des classements et des lots. */
    public function setStaff(Player $player, bool $staff): void
    {
        if ($player->is_staff === $staff) {
            return;
        }

        $player->forceFill(['is_staff' => $staff])->save();
        $this->leaderboards->rebuild();

        Audit::record('player.staff_changed', $player, ['is_staff' => ! $staff], ['is_staff' => $staff]);
    }

    private function setStatus(Player $player, string $status): void
    {
        if ($player->status === $status) {
            return;
        }

        $before = $player->status;
        $player->forceFill(['status' => $status])->save();
        $this->leaderboards->rebuild();

        // Pas de pseudo au journal, qui ne s'efface pas : l'écran du journal le lit dans la table des joueurs.
        Audit::record("player.{$status}", $player, ['status' => $before], ['status' => $status]);
    }
}
