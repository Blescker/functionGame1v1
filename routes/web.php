<?php

use App\Livewire\GameRoom;
use App\Livewire\Landing;
use Illuminate\Support\Facades\Route;

Route::get('/', Landing::class)->name('landing');
Route::get('/sala/{code}', GameRoom::class)->name('game.room');
