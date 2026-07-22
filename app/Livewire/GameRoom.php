<?php

namespace App\Livewire;

use App\Models\Player;
use App\Models\Room;
use App\Services\GameService;
use App\Support\Game\GameException;
use App\Support\MathExpr\MathExpressionException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class GameRoom extends Component
{
    public string $code;

    public ?int $playerId = null;

    public string $joinName = '';

    public string $expression = '';

    public ?string $error = null;

    public ?string $joinError = null;

    public function mount(string $code): void
    {
        $this->code = strtoupper($code);

        $room = Room::where('code', $this->code)->first();

        if (! $room) {
            abort(404, 'Esa sala no existe.');
        }

        $token = session('player_token');

        if ($token) {
            $player = Player::where('room_id', $room->id)->where('token', $token)->first();
            $this->playerId = $player?->id;
        }
    }

    #[Computed]
    public function room(): Room
    {
        return Room::with([
            'players' => fn ($q) => $q->orderBy('slot'),
            'moves' => fn ($q) => $q->orderByDesc('id')->with('player')->limit(20),
        ])->where('code', $this->code)->firstOrFail();
    }

    #[Computed]
    public function me(): ?Player
    {
        return $this->playerId ? Player::find($this->playerId) : null;
    }

    #[Computed]
    public function opponent(): ?Player
    {
        return $this->me?->opponent();
    }

    protected function getListeners(): array
    {
        $room = Room::where('code', $this->code)->first();

        if (! $room) {
            return [];
        }

        $channel = "echo-private:room.{$room->id}";

        return [
            "{$channel},.game.started" => '$refresh',
            "{$channel},.shot.fired" => '$refresh',
            "{$channel},.turn.skipped" => '$refresh',
            "{$channel},.rematch.started" => '$refresh',
        ];
    }

    public function joinRoom(GameService $game): void
    {
        $this->joinError = null;

        $this->validate([
            'joinName' => ['required', 'string', 'min:2', 'max:20'],
        ], [], ['joinName' => 'nombre']);

        try {
            $result = $game->joinRoom($this->code, $this->joinName);
        } catch (GameException $e) {
            $this->joinError = $e->getMessage();

            return;
        }

        session(['player_token' => $result['player']->token]);
        $this->playerId = $result['player']->id;
        unset($this->room);
    }

    public function fire(GameService $game): void
    {
        $this->error = null;

        if (! $this->me) {
            $this->error = 'No perteneces a esta sala.';

            return;
        }

        $expression = $this->expression;

        try {
            $result = $game->fireShot($this->room, $this->me, $expression);
            $this->expression = '';

            // Animate the shooter's own shot directly from this response
            // instead of relying on the Reverb broadcast reaching this same
            // browser — that broadcast can race the private channel's own
            // subscription handshake (most likely right after the game just
            // started) and arrive too late or not at all, silently skipping
            // the animation for the player who fired.
            $this->dispatch(
                'shot-fired-self',
                shooterId: $this->me->id,
                expression: $expression,
                hit: $result['hit'],
                damage: $result['damage'],
                destroyedIndices: $result['destroyedIndices'],
                opponentId: $result['opponentId'],
                opponentLifePoints: $result['opponentLifePoints'],
                gameOver: $result['gameOver'],
            );
        } catch (GameException|MathExpressionException $e) {
            $this->error = $e->getMessage();
        }

        unset($this->room, $this->me, $this->opponent);
    }

    public function skipTurn(GameService $game): void
    {
        if (! $this->me) {
            return;
        }

        try {
            $game->skipTurn($this->room, $this->me);
        } catch (GameException) {
            // Turn already changed by the time the timer fired client-side — ignore.
        }

        unset($this->room, $this->me, $this->opponent);
    }

    public function rematch(GameService $game): void
    {
        try {
            $game->rematch($this->room);
        } catch (GameException $e) {
            $this->error = $e->getMessage();
        }

        unset($this->room, $this->me, $this->opponent);
    }

    public function render()
    {
        return view('livewire.game-room');
    }
}
