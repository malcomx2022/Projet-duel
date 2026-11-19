<?php

namespace App\Console\Commands;

use App\Models\Player;
use App\Services\Audit;
use Illuminate\Console\Command;

class MarkStaffPlayer extends Command
{
    protected $signature = 'players:staff
        {player : Identifiant du joueur, ou son pseudo s\'il est seul à le porter}
        {--remove : Retire la marque}';

    protected $description = "Marque un compte de l'équipe : ses parties servent d'adversaire, mais il sort des classements et des lots.";

    public function handle(): int
    {
        $search = $this->argument('player');
        $players = Player::where('id', $search)->orWhere('nickname', $search)->get();

        if ($players->isEmpty()) {
            $this->error("Aucun joueur pour « {$search} ».");

            return self::FAILURE;
        }

        // Les pseudos ne sont pas uniques : en cas de doute, on demande l'identifiant.
        if ($players->count() > 1) {
            $this->error("Plusieurs joueurs portent ce pseudo. Relancez avec l'identifiant :");
            $players->each(fn (Player $player) => $this->line("  {$player->id}  {$player->nickname}  {$player->city}"));

            return self::FAILURE;
        }

        $player = $players->first();
        $staff = ! $this->option('remove');

        if ($player->is_staff !== $staff) {
            $player->is_staff = $staff;
            $player->save();

            Audit::record('player.staff_changed', $player, ['is_staff' => ! $staff], ['nickname' => $player->nickname, 'is_staff' => $staff]);
        }

        $this->info($staff
            ? "{$player->nickname} est marqué comme compte de l'équipe."
            : "{$player->nickname} n'est plus un compte de l'équipe.");

        return self::SUCCESS;
    }
}
