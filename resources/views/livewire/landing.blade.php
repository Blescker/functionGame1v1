<div class="min-h-screen flex flex-col items-center justify-center px-4 py-12">
    <div class="text-center mb-10">
        <h1 class="text-5xl font-black tracking-tight bg-gradient-to-r from-sky-400 to-orange-400 bg-clip-text text-transparent">
            FuncWar
        </h1>
        <p class="mt-3 text-slate-400 max-w-md mx-auto">
            Escribe funciones matemáticas, grafícalas en el campo de batalla y derriba la nave de tu rival. 1 contra 1, en tiempo real.
        </p>
    </div>

    <div class="grid gap-6 sm:grid-cols-2 w-full max-w-3xl">
        <div class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6">
            <h2 class="text-lg font-semibold text-sky-400 mb-4">Crear una sala</h2>

            <form wire:submit="createRoom" class="space-y-3">
                <input
                    type="text"
                    wire:model="createName"
                    placeholder="Tu nombre"
                    maxlength="20"
                    class="w-full rounded-lg bg-slate-800 border border-slate-700 px-4 py-2.5 text-slate-100 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-sky-500"
                >
                @error('createName')
                    <p class="text-sm text-red-400">{{ $message }}</p>
                @enderror

                @if ($createError)
                    <p class="text-sm text-red-400">{{ $createError }}</p>
                @endif

                <button
                    type="submit"
                    class="w-full rounded-lg bg-sky-500 hover:bg-sky-400 text-slate-950 font-semibold py-2.5 transition"
                    wire:loading.attr="disabled"
                    wire:target="createRoom"
                >
                    Crear sala
                </button>
            </form>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6">
            <h2 class="text-lg font-semibold text-orange-400 mb-4">Unirse a una sala</h2>

            <form wire:submit="joinRoom" class="space-y-3">
                <input
                    type="text"
                    wire:model="joinName"
                    placeholder="Tu nombre"
                    maxlength="20"
                    class="w-full rounded-lg bg-slate-800 border border-slate-700 px-4 py-2.5 text-slate-100 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-orange-500"
                >
                @error('joinName')
                    <p class="text-sm text-red-400">{{ $message }}</p>
                @enderror

                <input
                    type="text"
                    wire:model="joinCode"
                    placeholder="Código de la sala"
                    maxlength="6"
                    class="w-full rounded-lg bg-slate-800 border border-slate-700 px-4 py-2.5 uppercase tracking-widest text-slate-100 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-orange-500"
                >
                @error('joinCode')
                    <p class="text-sm text-red-400">{{ $message }}</p>
                @enderror

                @if ($joinError)
                    <p class="text-sm text-red-400">{{ $joinError }}</p>
                @endif

                <button
                    type="submit"
                    class="w-full rounded-lg bg-orange-500 hover:bg-orange-400 text-slate-950 font-semibold py-2.5 transition"
                    wire:loading.attr="disabled"
                    wire:target="joinRoom"
                >
                    Unirse
                </button>
            </form>
        </div>
    </div>

    <p class="mt-10 text-xs text-slate-600">
        Funciones soportadas: + − × ÷ ^, sin, cos, tan, sqrt, abs, ln, log, exp, pi, e — usa <code class="text-slate-500">x</code> como variable.
    </p>
</div>
