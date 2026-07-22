<?php

namespace App\Events;

use App\Models\Player;
use App\Models\Room;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class ShotFired implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  array<int, int>  $destroyedIndices  Indices into the opponent's
     *                                              life_points array destroyed by this shot.
     */
    public function __construct(
        public Room $room,
        public Player $shooter,
        public string $expression,
        public bool $hit,
        public int $damage,
        public array $destroyedIndices,
        public bool $gameOver,
    ) {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('room.'.$this->room->id)];
    }

    public function broadcastAs(): string
    {
        return 'shot.fired';
    }

    public function broadcastWith(): array
    {
        $opponent = $this->shooter->opponent();

        return [
            'shooterId' => $this->shooter->id,
            'expression' => $this->expression,
            'hit' => $this->hit,
            'damage' => $this->damage,
            'destroyedIndices' => $this->destroyedIndices,
            'opponentId' => $opponent?->id,
            'opponentLifePoints' => $opponent?->life_points,
            'gameOver' => $this->gameOver,
            'winnerId' => $this->gameOver ? $this->shooter->id : null,
            'nextTurnPlayerId' => $this->room->turn_player_id,
        ];
    }
}
