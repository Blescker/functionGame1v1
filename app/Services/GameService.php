<?php

namespace App\Services;

use App\Events\GameStarted;
use App\Events\RematchStarted;
use App\Events\ShotFired;
use App\Events\TurnSkipped;
use App\Models\Move;
use App\Models\Player;
use App\Models\Room;
use App\Support\Game\GameConstants as C;
use App\Support\Game\GameException;
use App\Support\MathExpr\MathExpression;
use Illuminate\Support\Str;

class GameService
{
    /**
     * @return array{room: Room, player: Player}
     */
    public function createRoom(string $name): array
    {
        $room = Room::create([
            'code' => $this->generateUniqueCode(),
            'status' => 'waiting',
        ]);

        $player = Player::create([
            'room_id' => $room->id,
            'name' => $name,
            'slot' => 1,
            'life_points' => $this->freshLifePoints(),
            'life_point_offsets' => $this->randomLifePointOffsets(),
            'pos_x' => C::SHIP_POS_X[1],
            'color' => C::PLAYER_COLORS[1],
            'token' => (string) Str::uuid(),
        ]);

        return ['room' => $room, 'player' => $player];
    }

    /**
     * @return array{room: Room, player: Player}
     */
    public function joinRoom(string $code, string $name): array
    {
        $room = Room::where('code', strtoupper(trim($code)))->first();

        if (! $room) {
            throw new GameException('No existe ninguna sala con ese código.');
        }

        if ($room->status !== 'waiting') {
            throw new GameException('Esa sala ya no acepta jugadores.');
        }

        if ($room->players()->count() >= 2) {
            throw new GameException('La sala ya está llena.');
        }

        $player = Player::create([
            'room_id' => $room->id,
            'name' => $name,
            'slot' => 2,
            'life_points' => $this->freshLifePoints(),
            'life_point_offsets' => $this->randomLifePointOffsets(),
            'pos_x' => C::SHIP_POS_X[2],
            'color' => C::PLAYER_COLORS[2],
            'token' => (string) Str::uuid(),
        ]);

        $this->startGame($room->fresh());

        return ['room' => $room->fresh(), 'player' => $player];
    }

    public function startGame(Room $room): void
    {
        $players = $room->players()->get();

        if ($players->count() < 2) {
            return;
        }

        $starter = $players->random();

        $room->update([
            'status' => 'playing',
            'turn_player_id' => $starter->id,
        ]);

        broadcast(new GameStarted($room->fresh(['players'])));
    }

    /**
     * @return array{hit: bool, damage: int, gameOver: bool, destroyedIndices: array<int, int>, opponentId: int, opponentLifePoints: array<int, bool>}
     */
    public function fireShot(Room $room, Player $shooter, string $expression): array
    {
        if ($room->status !== 'playing') {
            throw new GameException('La partida no está en curso.');
        }

        if ($room->turn_player_id !== $shooter->id) {
            throw new GameException('No es tu turno.');
        }

        $math = new MathExpression($expression);

        $opponent = $shooter->opponent();

        if (! $opponent) {
            throw new GameException('No hay rival en la sala.');
        }

        $lifePoints = $opponent->life_points;
        $destroyedIndices = [];

        foreach ($opponent->lifePointCoordinates() as $index => $point) {
            if (! $point['alive']) {
                continue;
            }

            $y = $math->evaluate($point['x']);

            if ($y !== null && abs($y - $point['y']) <= C::LIFE_POINT_HIT_RADIUS) {
                $lifePoints[$index] = false;
                $destroyedIndices[] = $index;
            }
        }

        $hit = count($destroyedIndices) > 0;
        $damage = count($destroyedIndices);

        Move::create([
            'room_id' => $room->id,
            'player_id' => $shooter->id,
            'expression' => $expression,
            'hit' => $hit,
            'damage' => $hit ? $damage : null,
        ]);

        $gameOver = false;

        if ($hit) {
            $opponent->life_points = $lifePoints;
            $opponent->save();
            $gameOver = $opponent->isDefeated();
        }

        if ($gameOver) {
            $room->update([
                'status' => 'finished',
                'winner_player_id' => $shooter->id,
                'turn_player_id' => null,
            ]);
        } else {
            $room->update(['turn_player_id' => $opponent->id]);
        }

        broadcast(new ShotFired(
            room: $room->fresh(['players']),
            shooter: $shooter,
            expression: $expression,
            hit: $hit,
            damage: $damage,
            destroyedIndices: $destroyedIndices,
            gameOver: $gameOver,
        ));

        return [
            'hit' => $hit,
            'damage' => $damage,
            'gameOver' => $gameOver,
            'destroyedIndices' => $destroyedIndices,
            'opponentId' => $opponent->id,
            'opponentLifePoints' => $opponent->fresh()->life_points,
        ];
    }

    public function skipTurn(Room $room, Player $player): void
    {
        if ($room->status !== 'playing' || $room->turn_player_id !== $player->id) {
            throw new GameException('No puedes saltar este turno.');
        }

        $opponent = $player->opponent();

        Move::create([
            'room_id' => $room->id,
            'player_id' => $player->id,
            'expression' => '(sin disparo — se acabó el tiempo)',
            'hit' => false,
            'damage' => null,
        ]);

        $room->update(['turn_player_id' => $opponent->id]);

        broadcast(new TurnSkipped($room->fresh(['players']), $player));
    }

    public function rematch(Room $room): void
    {
        if ($room->status !== 'finished') {
            throw new GameException('La partida todavía no ha terminado.');
        }

        $loserId = null;

        foreach ($room->players as $player) {
            $player->life_points = $this->freshLifePoints();
            $player->life_point_offsets = $this->randomLifePointOffsets();
            $player->save();

            if ($player->id !== $room->winner_player_id) {
                $loserId = $player->id;
            }
        }

        $room->update([
            'status' => 'playing',
            'winner_player_id' => null,
            'turn_player_id' => $loserId,
        ]);

        broadcast(new RematchStarted($room->fresh(['players'])));
    }

    /**
     * @return array<int, bool>
     */
    private function freshLifePoints(): array
    {
        return array_fill(0, C::LIFE_POINT_COUNT, true);
    }

    /**
     * Scatters this duel's life points fresh: split evenly across both sides
     * of the ship, one random x per slot (so points never bunch up) and a
     * random height, so no two duels ever lay out the same.
     *
     * @return array<int, array{0: float, 1: float}>
     */
    private function randomLifePointOffsets(): array
    {
        $perSide = intdiv(C::LIFE_POINT_COUNT, 2);
        $slotWidth = (C::LIFE_POINT_DX_MAX - C::LIFE_POINT_DX_MIN) / $perSide;
        $offsets = [];

        foreach ([-1, 1] as $sign) {
            for ($slot = 0; $slot < $perSide; $slot++) {
                $slotStart = C::LIFE_POINT_DX_MIN + $slot * $slotWidth;
                $dx = $sign * ($slotStart + $this->randomFloat(0, $slotWidth));
                $dy = $this->randomFloat(C::LIFE_POINT_DY_MIN, C::LIFE_POINT_DY_MAX);

                $offsets[] = [round($dx, 3), round($dy, 3)];
            }
        }

        shuffle($offsets);

        return $offsets;
    }

    private function randomFloat(float $min, float $max): float
    {
        return $min + (random_int(0, 1_000_000) / 1_000_000) * ($max - $min);
    }

    private function generateUniqueCode(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < C::ROOM_CODE_LENGTH; $i++) {
                $code .= C::ROOM_CODE_ALPHABET[random_int(0, strlen(C::ROOM_CODE_ALPHABET) - 1)];
            }
        } while (Room::where('code', $code)->exists());

        return $code;
    }
}
