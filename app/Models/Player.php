<?php

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Doubles as the broadcasting "user" for private/presence channel auth
 * (see Auth::viaRequest('player-token', ...) in AppServiceProvider) — this
 * app has no login system, so a Player's session token stands in for it.
 */
class Player extends Model implements AuthenticatableContract
{
    use Authenticatable;

    protected $fillable = [
        'room_id',
        'name',
        'slot',
        'life_points',
        'life_point_offsets',
        'pos_x',
        'color',
        'token',
    ];

    protected $casts = [
        'life_points' => 'array',
        'life_point_offsets' => 'array',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function moves(): HasMany
    {
        return $this->hasMany(Move::class);
    }

    public function opponent(): ?Player
    {
        return $this->room->players->firstWhere('id', '!=', $this->id);
    }

    public function aliveCount(): int
    {
        return count(array_filter($this->life_points));
    }

    public function isDefeated(): bool
    {
        return $this->aliveCount() === 0;
    }

    /**
     * @return array<int, array{x: float, y: float, alive: bool}>
     */
    public function lifePointCoordinates(): array
    {
        return array_map(
            fn (array $offset, bool $alive) => [
                'x' => round($this->pos_x + $offset[0], 4),
                'y' => round($offset[1], 4),
                'alive' => $alive,
            ],
            $this->life_point_offsets,
            $this->life_points,
        );
    }
}
