<?php

use App\Models\Player;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('room.{roomId}', function (?Player $user, $roomId) {
    return $user && (int) $user->room_id === (int) $roomId;
});

Broadcast::channel('room.{roomId}.presence', function (?Player $user, $roomId) {
    if (! $user || (int) $user->room_id !== (int) $roomId) {
        return false;
    }

    return [
        'id' => $user->id,
        'name' => $user->name,
        'slot' => $user->slot,
    ];
});
