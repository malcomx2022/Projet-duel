<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Le duel direct est clos. Le résultat dépend du joueur : chacun le lit par GET /duels/{id}. */
class DuelFinished implements ShouldBroadcastNow
{
    public function __construct(public readonly string $duelId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("duel.{$this->duelId}");
    }

    public function broadcastAs(): string
    {
        return 'duel.finished';
    }

    /** @return array{duel_id: string} */
    public function broadcastWith(): array
    {
        return ['duel_id' => $this->duelId];
    }
}
