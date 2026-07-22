@php
    use App\Support\Game\GameConstants;
    use Illuminate\Support\Str;

    $room = $this->room;
    $me = $this->me;
    $opponent = $this->opponent;
    $isMyTurn = $room->status === 'playing' && $me && $room->turn_player_id === $me->id;
@endphp

<div class="min-h-screen px-4 py-6 max-w-4xl mx-auto">
    <header class="flex items-center justify-between mb-6">
        <a href="{{ route('landing') }}" class="text-xl font-black bg-gradient-to-r from-sky-400 to-orange-400 bg-clip-text text-transparent">
            FuncWar
        </a>

        <div
            x-data="{ copied: false }"
            class="flex items-center gap-2 rounded-full border border-slate-800 bg-slate-900/60 px-4 py-1.5 text-sm"
        >
            <span class="text-slate-500">Sala</span>
            <span class="font-mono tracking-widest text-slate-200">{{ $room->code }}</span>
            <button
                type="button"
                x-on:click="
                    navigator.clipboard.writeText(window.location.href);
                    copied = true;
                    setTimeout(() => copied = false, 1500);
                "
                class="text-slate-500 hover:text-sky-400 transition"
            >
                <span x-show="!copied">Copiar enlace</span>
                <span x-show="copied" class="text-emerald-400">¡Copiado!</span>
            </button>
        </div>
    </header>

    @if (! $me)
        {{-- Visitor without a seat in this room --}}
        @if ($room->status === 'waiting' && $room->players->count() < 2)
            <div class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6 max-w-sm mx-auto">
                <h2 class="text-lg font-semibold text-sky-400 mb-4">Unirte a esta batalla</h2>

                <form wire:submit="joinRoom" class="space-y-3">
                    <input
                        type="text"
                        wire:model="joinName"
                        placeholder="Tu nombre"
                        maxlength="20"
                        class="w-full rounded-lg bg-slate-800 border border-slate-700 px-4 py-2.5 text-slate-100 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-sky-500"
                    >
                    @error('joinName')
                        <p class="text-sm text-red-400">{{ $message }}</p>
                    @enderror

                    @if ($joinError)
                        <p class="text-sm text-red-400">{{ $joinError }}</p>
                    @endif

                    <button
                        type="submit"
                        class="w-full rounded-lg bg-sky-500 hover:bg-sky-400 text-slate-950 font-semibold py-2.5 transition"
                    >
                        Entrar a la sala
                    </button>
                </form>
            </div>
        @else
            <div class="text-center text-slate-400 mt-16">
                <p>No puedes entrar a esta sala (ya está llena o la partida terminó).</p>
                <a href="{{ route('landing') }}" class="text-sky-400 hover:underline">Volver al inicio</a>
            </div>
        @endif
    @else
        {{--
            Waiting, playing or finished — always the same root element once
            $me exists. Crucially, the canvas below is now ALWAYS rendered
            here (not only once the game starts): that way it mounts a single
            time, during this player's normal initial page load, instead of
            being created later by a Livewire DOM morph triggered by the
            ".game.started" broadcast. That morph-driven creation was the
            root cause of the black-screen-at-match-start bug — Alpine's
            init() could run on a canvas node whose layout/size wasn't fully
            settled yet as part of an async broadcast-triggered patch. With
            the canvas already alive from page load, ".game.started" only
            ever needs to update the players array (see onRosterEvent in
            game-room.js), never create/replace the canvas itself.
        --}}
        <div
            x-data="gameRoomPage({
                roomId: {{ $room->id }},
                myPlayerId: {{ $me->id }},
                fieldMinX: {{ GameConstants::FIELD_MIN_X }},
                fieldMaxX: {{ GameConstants::FIELD_MAX_X }},
                fieldMaxY: {{ GameConstants::FIELD_MAX_Y }},
                turnSeconds: {{ GameConstants::TURN_SECONDS }},
                lifePointHitRadius: {{ GameConstants::LIFE_POINT_HIT_RADIUS }},
                players: @js($room->players->map(fn ($p) => [
                    'id' => $p->id,
                    'posX' => (float) $p->pos_x,
                    'color' => $p->color,
                    'name' => $p->name,
                    'lifePoints' => $p->life_points,
                    'lifeOffsets' => $p->life_point_offsets,
                ])->values()),
            })"
            x-on:destroy="destroy()"
        >
            @if ($room->status === 'waiting')
                <div class="text-center mt-8 mb-6">
                    <div class="animate-pulse text-slate-400 mb-4">Esperando a tu rival…</div>
                    <p class="text-slate-500 text-sm">Comparte el código <span class="font-mono text-slate-200">{{ $room->code }}</span> o el enlace de esta página.</p>
                </div>
            @else
                {{-- Life-point counters (the points themselves are drawn on the canvas) --}}
                <div class="grid grid-cols-2 gap-4 mb-4">
                    @foreach ($room->players as $p)
                        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-3">
                            <div class="flex items-center justify-between text-sm mb-1">
                                <span class="font-semibold" style="color: {{ $p->color }}">
                                    {{ $p->name }} @if ($me && $p->id === $me->id) (tú) @endif
                                </span>
                                <span class="text-slate-400">{{ $p->aliveCount() }} / {{ GameConstants::LIFE_POINT_COUNT }} puntos</span>
                            </div>
                            <div class="flex gap-1">
                                @foreach ($p->life_points as $alive)
                                    <span
                                        class="h-2 flex-1 rounded-full"
                                        style="background-color: {{ $alive ? $p->color : 'rgba(148,163,184,0.2)' }}"
                                    ></span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Turn indicator --}}
                <div class="text-center mb-3">
                    @if ($room->status === 'finished')
                        <span class="text-lg font-bold text-amber-400">
                            🏆 {{ $room->winner?->name }} gana la partida
                        </span>
                    @else
                        <span class="text-sm">
                            <span class="{{ $isMyTurn ? 'text-emerald-400 font-semibold' : 'text-slate-400' }}">
                                {{ $isMyTurn ? 'Tu turno' : ($room->turnPlayer?->name.' está pensando…') }}
                            </span>
                            <span class="text-slate-600 mx-2">·</span>
                            <span x-text="secondsLeft" class="font-mono text-slate-400"></span><span class="text-slate-600">s</span>
                        </span>
                    @endif
                </div>
            @endif

            {{-- Canvas: always present, see note above. --}}
            <div class="rounded-2xl border border-slate-800 overflow-hidden mb-4">
                <canvas x-ref="canvas" wire:ignore class="block w-full"></canvas>
            </div>

            @if ($room->status === 'finished')
                <div class="text-center mb-6">
                    <button
                        type="button"
                        wire:click="rematch"
                        class="rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-semibold px-6 py-2.5 transition"
                    >
                        Revancha
                    </button>
                </div>
            @elseif ($room->status === 'playing')
                {{-- Fire form --}}
                <form wire:submit.prevent="fire" class="mb-2">
                    <div class="flex gap-2">
                        <span class="flex items-center px-3 rounded-lg bg-slate-800 border border-slate-700 text-slate-400 font-mono">f(x) =</span>
                        <input
                            type="text"
                            wire:model="expression"
                            x-on:input="updatePreview($event.target.value)"
                            placeholder="x^2 - 5"
                            autocomplete="off"
                            @disabled(! $isMyTurn)
                            class="flex-1 rounded-lg bg-slate-800 border border-slate-700 px-4 py-2.5 font-mono text-slate-100 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-sky-500 disabled:opacity-40"
                        >
                        <button
                            type="submit"
                            @disabled(! $isMyTurn)
                            class="rounded-lg bg-sky-500 hover:bg-sky-400 disabled:opacity-30 disabled:hover:bg-sky-500 text-slate-950 font-semibold px-6 py-2.5 transition"
                            wire:loading.attr="disabled"
                            wire:target="fire"
                        >
                            Disparar
                        </button>
                    </div>
                    <p class="text-xs text-slate-600 mt-1" x-show="previewError" x-text="previewError"></p>
                    @if ($error)
                        <p class="text-sm text-red-400 mt-1">{{ $error }}</p>
                    @endif
                </form>
            @endif

            {{-- Battle log --}}
            <div class="rounded-xl border border-slate-800 bg-slate-900/40 p-3 max-h-48 overflow-y-auto text-sm space-y-1">
                @forelse ($room->moves as $move)
                    <div class="flex items-center gap-2">
                        <span class="{{ $move->hit ? 'text-emerald-400' : 'text-slate-600' }}">{{ $move->hit ? '✓' : '·' }}</span>
                        <span class="font-semibold" style="color: {{ $move->player->color }}">{{ $move->player->name }}</span>
                        <span class="font-mono text-slate-400">f(x) = {{ $move->expression }}</span>
                        @if ($move->hit)
                            <span class="text-emerald-400 ml-auto">+{{ $move->damage }} {{ Str::plural('punto', $move->damage) }} destruido{{ $move->damage === 1 ? '' : 's' }}</span>
                        @endif
                    </div>
                @empty
                    <p class="text-slate-600">Aún no hay disparos.</p>
                @endforelse
            </div>
        </div>
    @endif
</div>
