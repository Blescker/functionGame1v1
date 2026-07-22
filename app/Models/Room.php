<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    protected $fillable = [
        'code',
        'status',
        'turn_player_id',
        'winner_player_id',
    ];

    public function players(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    public function moves(): HasMany
    {
        return $this->hasMany(Move::class);
    }

    public function turnPlayer(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'turn_player_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'winner_player_id');
    }
}
