import { MathExpression } from '../math-expr';
import { Battlefield } from '../graphwar-canvas';

export function gameRoomPage(config) {
    return {
        battlefield: null,
        previewError: null,
        secondsLeft: config.turnSeconds,
        timerInterval: null,

        init() {
            this.battlefield = new Battlefield(this.$refs.canvas, {
                fieldMinX: config.fieldMinX,
                fieldMaxX: config.fieldMaxX,
                fieldMaxY: config.fieldMaxY,
                players: config.players,
            });

            if (config.roomId && window.Echo) {
                const channel = window.Echo.private(`room.${config.roomId}`);

                // Skip our own shots here — they're animated instantly via
                // the 'shot-fired-self' Livewire dispatch below instead,
                // since waiting on this broadcast to round-trip back to
                // ourselves can race the channel's own subscription and
                // silently miss the very first shot of a match.
                channel.listen('.shot.fired', (e) => {
                    if (e.shooterId !== config.myPlayerId) this.onShotFired(e);
                });
                channel.listen('.game.started', (e) => this.onRosterEvent(e));
                channel.listen('.turn.skipped', () => this.resetTimer());
                channel.listen('.rematch.started', (e) => this.onRosterEvent(e));
            }

            this.$wire.on('shot-fired-self', (e) => this.onShotFired(e));

            this.resetTimer();
        },

        onRosterEvent(e) {
            if (e.players) {
                this.battlefield.setPlayers(e.players.map((p) => ({
                    id: p.id,
                    posX: p.posX,
                    color: p.color,
                    name: p.name,
                    lifePoints: p.lifePoints,
                    lifeOffsets: p.lifeOffsets,
                })));
            }

            this.battlefield.staticShot = null;
            this.battlefield.render();
            this.resetTimer();
        },

        updatePreview(expression) {
            this.previewError = null;

            if (!expression || !expression.trim()) {
                this.battlefield.clearPreview();

                return;
            }

            try {
                const math = new MathExpression(expression);
                const points = math.sample(config.fieldMinX, config.fieldMaxX, 0.1);
                this.battlefield.setPreview(points);
            } catch (e) {
                this.previewError = e.message ?? 'Expresión inválida.';
                this.battlefield.clearPreview();
            }
        },

        onShotFired(e) {
            const shooter = config.players.find((p) => p.id === e.shooterId);

            let points = [];

            try {
                const math = new MathExpression(e.expression);
                points = math.sample(config.fieldMinX, config.fieldMaxX, 0.1);
            } catch {
                points = [];
            }

            this.battlefield.animateShot(
                {
                    points,
                    color: shooter?.color ?? '#38bdf8',
                    opponentId: e.opponentId,
                    destroyedIndices: e.destroyedIndices ?? [],
                },
                () => {
                    if (e.opponentId && e.opponentLifePoints) {
                        this.battlefield.setPlayerLifePoints(e.opponentId, e.opponentLifePoints);
                        this.battlefield.render();
                    }

                    this.resetTimer();
                },
            );
        },

        resetTimer() {
            clearInterval(this.timerInterval);
            this.secondsLeft = config.turnSeconds;

            this.timerInterval = setInterval(() => {
                this.secondsLeft--;

                if (this.secondsLeft <= 0) {
                    clearInterval(this.timerInterval);
                    this.$wire.skipTurn();
                }
            }, 1000);
        },

        destroy() {
            this.battlefield?.destroy();
            clearInterval(this.timerInterval);
        },
    };
}

window.gameRoomPage = gameRoomPage;
