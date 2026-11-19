<?php

namespace App\Console\Commands;

use App\Services\Leaderboards;
use Illuminate\Console\Command;

class RebuildLeaderboards extends Command
{
    protected $signature = 'leaderboards:rebuild';

    protected $description = 'Vide les classements gardés en cache : ils se recalculent depuis la base à la prochaine lecture.';

    public function handle(Leaderboards $leaderboards): int
    {
        $leaderboards->rebuild();

        $this->info('Classements vidés du cache. La base fait foi.');

        return self::SUCCESS;
    }
}
