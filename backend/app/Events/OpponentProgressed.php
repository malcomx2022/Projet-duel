<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Un joueur d'un duel direct vient de répondre. Les deux joueurs reçoivent l'événement ; chacun ignore
 * celui de son propre côté. Il porte le score et le nombre de réponses, jamais la réponse choisie ni la bonne
 * réponse : l'adversaire n'a peut-être pas encore joué cette question.
 */
class OpponentProgressed implements ShouldBroadcastNow
{
    public function __construct(
        public readonly string $duelId,
        public readonly string $side,
        public readonly int $answered,
        public readonly int $score,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("duel.{$this->duelId}");
    }

    public function broadcastAs(): string
    {
        return 'opponent.progressed';
    }

    /** @return array{duel_id: string, side: string, answered: int, score: int} */
    public function broadcastWith(): array
    {
        return ['duel_id' => $this->duelId, 'side' => $this->side, 'answered' => $this->answered, 'score' => $this->score];
    }
}
