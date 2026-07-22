<?php

namespace App\Events;

use App\Models\Player;
use App\Models\Room;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class TurnSkipped implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Room $room, public Player $skippedPlayer)
    {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('room.'.$this->room->id)];
    }

    public function broadcastAs(): string
    {
        return 'turn.skipped';
    }

    public function broadcastWith(): array
    {
        return [
            'skippedPlayerId' => $this->skippedPlayer->id,
            'nextTurnPlayerId' => $this->room->turn_player_id,
        ];
    }
}
