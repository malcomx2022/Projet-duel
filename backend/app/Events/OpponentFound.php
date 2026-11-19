<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Un adversaire a rejoint le duel : il commence. La PWA relit alors GET /duels/{id}.
 * Diffusé tout de suite, sans file d'attente : le temps réel ne dépend pas d'un processus de plus.
 */
class OpponentFound implements ShouldBroadcastNow
{
    public function __construct(public readonly string $duelId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("duel.{$this->duelId}");
    }

    public function broadcastAs(): string
    {
        return 'opponent.found';
    }

    /** @return array{duel_id: string} */
    public function broadcastWith(): array
    {
        return ['duel_id' => $this->duelId];
    }
}
