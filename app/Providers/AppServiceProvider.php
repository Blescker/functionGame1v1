<?php

namespace App\Providers;

use App\Models\Player;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // This app has no login/registration — a Player's session token
        // stands in for a logged-in user, which is what lets private/presence
        // broadcast channels (which require Auth::user() to be non-null) work.
        Auth::viaRequest('player-token', function ($request) {
            $token = $request->session()->get('player_token');

            return $token ? Player::where('token', $token)->first() : null;
        });
    }
}
