<?php

namespace App\Support\Game;

class GameConstants
{
    public const FIELD_MIN_X = -20.0;

    public const FIELD_MAX_X = 20.0;

    public const FIELD_MAX_Y = 15.0;

    public const SAMPLE_STEP = 0.05;

    public const SHIP_POS_X = [
        1 => -15.0,
        2 => 15.0,
    ];

    /**
     * A player's "life" is this scatter of points floating around their ship,
     * stored per-player as [dx, dy] offsets from the ship's pos_x (dy measured
     * from the ground) and randomized fresh for every duel (see
     * GameService::randomLifePointOffsets()) so the layout is never the same
     * twice. Each point sits at its own x so a single shot can't graze all of
     * them at once. A shot destroys any alive point the curve passes within
     * LIFE_POINT_HIT_RADIUS of; losing all points loses the game.
     */
    public const LIFE_POINT_COUNT = 8;

    public const LIFE_POINT_DX_MIN = 1.5;

    public const LIFE_POINT_DX_MAX = 5.5;

    public const LIFE_POINT_DY_MIN = 0.5;

    public const LIFE_POINT_DY_MAX = 13.0;

    public const LIFE_POINT_HIT_RADIUS = 0.25;

    public const TURN_SECONDS = 45;

    public const ROOM_CODE_LENGTH = 6;

    // Excludes ambiguous characters (0/O, 1/I) to keep codes easy to read aloud.
    public const ROOM_CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const PLAYER_COLORS = [
        1 => '#38bdf8',
        2 => '#f97316',
    ];
}
