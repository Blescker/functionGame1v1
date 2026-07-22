<?php

namespace App\Events;

use App\Models\Room;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class RematchStarted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Room $room)
    {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('room.'.$this->room->id)];
    }

    public function broadcastAs(): string
    {
        return 'rematch.started';
    }

    public function broadcastWith(): array
    {
        return [
            'turnPlayerId' => $this->room->turn_player_id,
            'players' => $this->room->players->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slot' => $p->slot,
                'lifePoints' => $p->life_points,
                'lifeOffsets' => $p->life_point_offsets,
                'posX' => $p->pos_x,
                'color' => $p->color,
            ]),
        ];
    }
}
