import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

// Uses Pusher's own WebSocket infrastructure (not a process on our own
// server) — required on shared hosting, which can't run a persistent
// process like Reverb's `php artisan reverb:start`.
window.Echo = new Echo({
    broadcaster: 'pusher',
    key: import.meta.env.VITE_PUSHER_APP_KEY,
    cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER,
    forceTLS: true,
});
