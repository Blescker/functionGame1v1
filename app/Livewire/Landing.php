<?php

namespace App\Livewire;

use App\Services\GameService;
use App\Support\Game\GameException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Landing extends Component
{
    public string $createName = '';

    public string $joinName = '';

    public string $joinCode = '';

    public ?string $createError = null;

    public ?string $joinError = null;

    public function createRoom(GameService $game)
    {
        $this->createError = null;

        $this->validate([
            'createName' => ['required', 'string', 'min:2', 'max:20'],
        ], [], ['createName' => 'nombre']);

        $result = $game->createRoom($this->createName);

        session([
            'player_token' => $result['player']->token,
        ]);

        return redirect()->route('game.room', ['code' => $result['room']->code]);
    }

    public function joinRoom(GameService $game)
    {
        $this->joinError = null;

        $this->validate([
            'joinName' => ['required', 'string', 'min:2', 'max:20'],
            'joinCode' => ['required', 'string', 'size:6'],
        ], [], ['joinName' => 'nombre', 'joinCode' => 'código']);

        try {
            $result = $game->joinRoom($this->joinCode, $this->joinName);
        } catch (GameException $e) {
            $this->joinError = $e->getMessage();

            return;
        }

        session([
            'player_token' => $result['player']->token,
        ]);

        return redirect()->route('game.room', ['code' => $result['room']->code]);
    }

    public function render()
    {
        return view('livewire.landing');
    }
}
