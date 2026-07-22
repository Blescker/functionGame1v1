// Vanilla-JS canvas renderer/animator for the battlefield. No external
// libraries — grid, ships, curve reveal animation and impact effects are
// all drawn with plain 2D canvas primitives.

const MARGIN_PX = 28;

export class Battlefield {
    constructor(canvas, config) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');

        this.fieldMinX = config.fieldMinX;
        this.fieldMaxX = config.fieldMaxX;
        this.fieldMinY = config.fieldMinY ?? -2;
        this.fieldMaxY = config.fieldMaxY;

        this.players = config.players; // [{id, posX, color, name, lifePoints, lifeOffsets}]

        this.previewPoints = null;
        this.previewColor = '#94a3b8';
        this.staticShot = null; // { points, color, progress }
        this._pops = []; // transient destruction burst effects: { x, y, color, start }
        this._raf = null;
        this._popRaf = null;
        this._shotToken = 0;
        this._clearShotTimeout = null;

        this._resize();
        // The very first measurement can race the browser's layout pass
        // (especially right after Livewire inserts this canvas via a DOM
        // morph), reading a 0 width and leaving the canvas blank. Re-measure
        // once more after the next paint to self-correct.
        requestAnimationFrame(() => this._resize());
        this._resizeObserver = new ResizeObserver(() => this._resize());
        this._resizeObserver.observe(canvas.parentElement);

        this.render();
    }

    destroy() {
        if (this._raf) cancelAnimationFrame(this._raf);
        if (this._popRaf) cancelAnimationFrame(this._popRaf);
        clearTimeout(this._clearShotTimeout);
        this._resizeObserver?.disconnect();
    }

    setPlayers(players) {
        this.players = players;
    }

    setPlayerLifePoints(playerId, lifePoints) {
        const player = this.players.find((p) => p.id === playerId);

        if (player) {
            player.lifePoints = lifePoints;
        }
    }

    _resize() {
        const parent = this.canvas.parentElement;
        const dpr = window.devicePixelRatio || 1;
        const width = parent.clientWidth;
        const height = Math.round(width * 0.5);

        this.canvas.width = width * dpr;
        this.canvas.height = height * dpr;
        this.canvas.style.width = `${width}px`;
        this.canvas.style.height = `${height}px`;
        this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        this.width = width;
        this.height = height;

        this.render();
    }

    _toPx(x, y) {
        const usableW = this.width - MARGIN_PX * 2;
        const usableH = this.height - MARGIN_PX * 2;

        const px = MARGIN_PX + ((x - this.fieldMinX) / (this.fieldMaxX - this.fieldMinX)) * usableW;
        const py = MARGIN_PX + (1 - (y - this.fieldMinY) / (this.fieldMaxY - this.fieldMinY)) * usableH;

        return [px, py];
    }

    setPreview(points) {
        this.previewPoints = points;
        this.render();
    }

    clearPreview() {
        this.previewPoints = null;
        this.render();
    }

    render() {
        const { ctx, width, height } = this;

        ctx.clearRect(0, 0, width, height);

        // Sky background.
        ctx.fillStyle = '#0b1220';
        ctx.fillRect(0, 0, width, height);

        this._drawGrid();
        this._drawGround();

        if (this.staticShot) {
            this._drawCurve(this.staticShot.points, this.staticShot.color, this.staticShot.progress ?? 1);
        }

        if (this.previewPoints) {
            this._drawCurve(this.previewPoints, this.previewColor, 1, true);
        }

        this._drawShips();
        this._drawPops();
    }

    _drawGrid() {
        const { ctx } = this;
        ctx.lineWidth = 1;

        for (let x = Math.ceil(this.fieldMinX); x <= this.fieldMaxX; x++) {
            const [px] = this._toPx(x, 0);
            const [, pyTop] = this._toPx(x, this.fieldMaxY);
            const [, pyBottom] = this._toPx(x, this.fieldMinY);

            ctx.strokeStyle = x % 5 === 0 ? 'rgba(148,163,184,0.35)' : 'rgba(148,163,184,0.12)';
            ctx.beginPath();
            ctx.moveTo(px, pyTop);
            ctx.lineTo(px, pyBottom);
            ctx.stroke();
        }

        for (let y = Math.ceil(this.fieldMinY); y <= this.fieldMaxY; y++) {
            const [, py] = this._toPx(0, y);
            const [pxLeft] = this._toPx(this.fieldMinX, y);
            const [pxRight] = this._toPx(this.fieldMaxX, y);

            ctx.strokeStyle = y % 5 === 0 ? 'rgba(148,163,184,0.35)' : 'rgba(148,163,184,0.12)';
            ctx.beginPath();
            ctx.moveTo(pxLeft, py);
            ctx.lineTo(pxRight, py);
            ctx.stroke();
        }
    }

    _drawGround() {
        const { ctx, width } = this;
        const [, groundY] = this._toPx(0, 0);
        const [, bottomY] = this._toPx(0, this.fieldMinY);

        ctx.fillStyle = 'rgba(56,189,248,0.06)';
        ctx.fillRect(0, groundY, width, bottomY - groundY);

        ctx.strokeStyle = 'rgba(226,232,240,0.6)';
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.moveTo(0, groundY);
        ctx.lineTo(width, groundY);
        ctx.stroke();
    }

    _drawCurve(points, color, progress, dashed = false) {
        if (!points || points.length === 0) return;

        const { ctx } = this;
        const count = Math.max(1, Math.floor(points.length * progress));

        ctx.save();
        ctx.strokeStyle = color;
        ctx.lineWidth = 2.5;
        ctx.setLineDash(dashed ? [6, 6] : []);
        ctx.beginPath();

        let started = false;
        let lastX = null;

        for (let i = 0; i < count; i++) {
            const p = points[i];

            // Break the path if there's a gap in x (undefined region), so we
            // don't draw a straight line across an asymptote.
            if (lastX !== null && Math.abs(p.x - lastX) > 0.5) {
                started = false;
            }

            const [px, py] = this._toPx(p.x, p.y);

            if (!started) {
                ctx.moveTo(px, py);
                started = true;
            } else {
                ctx.lineTo(px, py);
            }

            lastX = p.x;
        }

        ctx.stroke();
        ctx.restore();
    }

    /**
     * Triggers a brief "burst" effect at a life point's coordinates the
     * instant the curve reveal passes over it and destroys it.
     */
    popAt(x, y, color) {
        this._pops.push({ x, y, color, start: performance.now() });
    }

    _drawPops() {
        const { ctx } = this;
        const durationMs = 900;
        const now = performance.now();

        this._pops = this._pops.filter((pop) => now - pop.start < durationMs);

        for (const pop of this._pops) {
            const t = (now - pop.start) / durationMs;
            const [px, py] = this._toPx(pop.x, pop.y);

            ctx.save();

            // Expanding shockwave ring.
            ctx.globalAlpha = Math.max(0, 1 - t * 1.3);
            ctx.strokeStyle = 'rgba(255,255,255,0.9)';
            ctx.lineWidth = Math.max(1, 4 * (1 - t));
            ctx.beginPath();
            ctx.arc(px, py, 6 + t * 34, 0, Math.PI * 2);
            ctx.stroke();

            // Bright core flash.
            ctx.globalAlpha = Math.max(0, 1 - t * 1.6);
            ctx.fillStyle = 'rgba(255,255,255,0.95)';
            ctx.beginPath();
            ctx.arc(px, py, Math.max(0, 12 * (1 - t)), 0, Math.PI * 2);
            ctx.fill();

            // Flying fragments in the player's own color.
            ctx.fillStyle = pop.color;
            ctx.globalAlpha = Math.max(0, 1 - t);
            const fragmentCount = 10;

            for (let i = 0; i < fragmentCount; i++) {
                const angle = (Math.PI * 2 * i) / fragmentCount + t;
                const r = 6 + t * 32;
                const size = Math.max(0.5, 4 * (1 - t));
                ctx.beginPath();
                ctx.arc(px + Math.cos(angle) * r, py + Math.sin(angle) * r, size, 0, Math.PI * 2);
                ctx.fill();
            }

            ctx.restore();
        }

        if (this._pops.length > 0 && !this._raf && !this._popRaf) {
            this._popRaf = requestAnimationFrame(() => {
                this._popRaf = null;
                this.render();
            });
        }
    }

    _drawShips() {
        const { ctx } = this;

        for (const player of this.players) {
            const [px, groundPy] = this._toPx(player.posX, 0);

            // Just a plain text label on the ground — no dot/marker here,
            // since a colored circle next to it reads as just another life
            // point and confuses players about what's actually destructible.
            ctx.save();
            ctx.fillStyle = player.color;
            ctx.font = 'bold 12px ui-sans-serif, system-ui';
            ctx.textAlign = 'center';
            ctx.fillText(player.name, px, groundPy + 16);
            ctx.restore();

            this._drawLifePoints(player);
        }
    }

    _drawLifePoints(player) {
        const { ctx } = this;
        const lifePoints = player.lifePoints ?? [];

        (player.lifeOffsets ?? []).forEach(([dx, dy], index) => {
            const alive = lifePoints[index] ?? true;
            const [px, py] = this._toPx(player.posX + dx, dy);

            ctx.save();
            ctx.beginPath();
            ctx.arc(px, py, 6, 0, Math.PI * 2);

            if (alive) {
                ctx.fillStyle = player.color;
                ctx.fill();
                ctx.strokeStyle = 'rgba(15,23,42,0.6)';
                ctx.lineWidth = 1.5;
                ctx.stroke();
            } else {
                ctx.strokeStyle = 'rgba(148,163,184,0.35)';
                ctx.lineWidth = 1.5;
                ctx.stroke();
            }

            ctx.restore();
        });
    }

    /**
     * Animates a shot's curve being revealed left-to-right, popping any of
     * the opponent's life points the instant the reveal passes over them.
     */
    animateShot({ points, color, opponentId, destroyedIndices = [] }, onDone) {
        const durationMs = 2600;
        const holdMs = 1200; // how long the finished curve stays visible before fading away
        const start = performance.now();

        this.previewPoints = null;
        this.staticShot = { points, color, progress: 0 };

        clearTimeout(this._clearShotTimeout);
        const shotToken = ++this._shotToken;

        const opponent = this.players.find((p) => p.id === opponentId);
        const pending = new Set(destroyedIndices);

        const popPending = (revealedX) => {
            if (!opponent) return;

            for (const index of [...pending]) {
                const [dx, dy] = (opponent.lifeOffsets ?? [])[index] ?? [0, 0];
                const pointX = opponent.posX + dx;

                if (revealedX === null || revealedX >= pointX) {
                    opponent.lifePoints[index] = false;
                    this.popAt(pointX, dy, opponent.color);
                    pending.delete(index);
                }
            }
        };

        const step = (now) => {
            const elapsed = now - start;
            const progress = Math.min(1, elapsed / durationMs);

            this.staticShot.progress = progress;

            if (points.length > 0) {
                const revealedCount = Math.max(1, Math.floor(points.length * progress));
                popPending(points[revealedCount - 1]?.x ?? null);
            }

            this.render();

            if (progress < 1) {
                this._raf = requestAnimationFrame(step);
            } else {
                this._raf = null;
                popPending(null); // catch any indices the sampled range didn't reach
                this.render();
                onDone?.();

                // Let the finished curve linger briefly so the shot's result is
                // readable, then clear it so it doesn't stay on screen and
                // clutter the field for the other player's turn.
                this._clearShotTimeout = setTimeout(() => {
                    if (this._shotToken !== shotToken) return;
                    this.staticShot = null;
                    this.render();
                }, holdMs);
            }
        };

        this._raf = requestAnimationFrame(step);
    }
}
