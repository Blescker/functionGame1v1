<?php

namespace Tests\Feature;

use App\Services\GameService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameRoomRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_page_renders_for_creator_while_waiting_and_after_game_starts(): void
    {
        $game = app(GameService::class);
        $created = $game->createRoom('Ana');

        $response = $this->withSession(['player_token' => $created['player']->token])
            ->get(route('game.room', ['code' => $created['room']->code]));

        $response->assertOk();
        $response->assertSee('Esperando a tu rival');
        $response->assertSee('gameRoomPage', false);

        $joined = $game->joinRoom($created['room']->code, 'Beto');

        $response = $this->withSession(['player_token' => $created['player']->token])
            ->get(route('game.room', ['code' => $created['room']->code]));

        $response->assertOk();
        $response->assertSee('Disparar');
        $response->assertDontSee('Esperando a tu rival');

        $response = $this->withSession(['player_token' => $joined['player']->token])
            ->get(route('game.room', ['code' => $created['room']->code]));

        $response->assertOk();
        $response->assertSee('Disparar');
    }
}
