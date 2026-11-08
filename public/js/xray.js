// The x-ray of the process: what FrankenPHP runs, animated by what it does.
// A request lights a Symfony thread up, which goes blank again: requests
// forget. Tasks fly to the room worker, whose count keeps growing: workers
// remember. Each publish goes to the hub, which pushes it to every phone.
import { decimal, number } from './live.js';

const W = 1680;
const H = 700;
const color = {
    request: '#4cc9f0',
    task: '#ff8a3d',
    push: '#3ddc97',
    change: '#b388ff',
    line: '#232b3b',
    card: '#131824',
    text: '#e6e9ef',
    muted: '#8a93a6',
};

const server = { x: 280, y: 6, w: 1250, h: 688 };
const caddy = { x: 316, y: 64, w: 180, h: 250 };
const hub = { x: 316, y: 390, w: 180, h: 250 };
const room = { x: 930, y: 64, w: 380, h: 250 };
const firehose = { x: 930, y: 390, w: 380, h: 170 };
const wikimedia = { x: 1546, y: 405, w: 134, h: 140 };
const PHONES = { x: 24, y: 70, cols: 10, rows: 28, gap: 21 };
const THREADS = { x: 610, y: 120, size: 84, gap: 28, cols: 2 };
const ANALYZERS = { x: 930, y: 604, size: 54, gap: 18, count: 4 };

const font = (size, weight = 600) => `${weight} ${size}px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif`;
const random = (min, max) => min + Math.random() * (max - min);

function phoneAt(i) {
    return [PHONES.x + (i % PHONES.cols) * PHONES.gap + 5, PHONES.y + Math.floor(i / PHONES.cols) * PHONES.gap + 5];
}

function threadAt(i) {
    return [THREADS.x + (i % THREADS.cols) * (THREADS.size + THREADS.gap), THREADS.y + Math.floor(i / THREADS.cols) * (THREADS.size + THREADS.gap)];
}

export class Xray {
    constructor(canvas) {
        this.ctx = canvas.getContext('2d');
        this.particles = [];
        this.threads = [];
        this.room = null;
        this.wiki = null;
        this.requestsRate = 0;
        this.analyzersBusy = 0;
        this.peaks = { requests: 0 };
        this.pending = { request: 0, task: 0, change: 0 };
        this.flash = 0;
        this.running = false;
        this.previous = null;
    }

    start() {
        if (this.running) return;
        this.running = true;
        let last = performance.now();
        const frame = (now) => {
            if (!this.running) return;
            this.step(Math.min(0.1, (now - last) / 1000));
            last = now;
            this.draw();
            requestAnimationFrame(frame);
        };
        requestAnimationFrame(frame);
    }

    stop() {
        this.running = false;
        this.particles = [];
    }

    // the threads of the process and the busy workers, from /talk/xray
    sample(data) {
        const now = performance.now() / 1000;
        this.threads = data.threads.map((thread, i) => ({ glow: 0, weight: 0, ...this.threads[i], ...thread }));
        if (this.previous) {
            const elapsed = Math.max(0.05, now - this.previous.at);
            let total = 0;
            data.threads.forEach((thread, i) => {
                const delta = Math.max(0, thread.requests - (this.previous.threads[i]?.requests ?? thread.requests));
                total += delta;
                this.threads[i].weight = delta;
                this.threads[i].glow = Math.max(this.threads[i].glow, Math.min(1, delta / 3 + (thread.busy ? 0.4 : 0)));
            });
            this.requestsRate = 0.5 * this.requestsRate + 0.5 * (total / elapsed);
            this.peaks.requests = Math.max(this.peaks.requests, Math.round(this.requestsRate));
        }
        this.previous = { at: now, threads: data.threads };
        this.analyzersBusy = data.busy.analyzer ?? 0;
    }

    // each snapshot of the room worker is one publish
    onRoom(snapshot) {
        if (this.room && snapshot.run !== this.room.run) this.flash = 1;
        if (this.room && snapshot.startsAt !== this.room.startsAt) this.peaks.requests = 0;
        this.room = snapshot;
        if (!this.running) return;
        this.add([[room.x, room.y + 190], [hub.x + hub.w, hub.y + 60]], 0.35, color.push, 5, () => this.fanOut());
    }

    onWiki(snapshot) {
        this.wiki = snapshot;
        if (this.running) this.add([[firehose.x, firehose.y + 120], [hub.x + hub.w, hub.y + 150]], 0.35, color.push, 4);
    }

    lit() {
        return Math.min(PHONES.cols * PHONES.rows, this.room?.phones ?? 0);
    }

    fanOut() {
        const lit = this.lit();
        const from = [hub.x, hub.y + 60];
        if (!lit) {
            this.add([from, [0, random(380, 460)]], 0.45, color.push, 3);

            return;
        }
        for (let i = 0; i < Math.min(18, lit); i++) this.add([from, phoneAt(Math.floor(Math.random() * lit))], random(0.35, 0.6), color.push, 3);
    }

    add(points, duration, fill, radius, done = null) {
        if (this.particles.length > 1500) return;
        const lengths = points.slice(1).map((point, i) => Math.hypot(point[0] - points[i][0], point[1] - points[i][1]));
        this.particles.push({ points, lengths, total: lengths.reduce((a, b) => a + b, 0), t: 0, duration, fill, radius, done });
    }

    pickThread() {
        const weights = this.threads.map((thread) => thread.weight);
        const sum = weights.reduce((a, b) => a + b, 0);
        let pick = Math.random() * (sum || this.threads.length);
        for (let i = 0; i < this.threads.length; i++) {
            pick -= sum ? weights[i] : 1;
            if (pick <= 0) return i;
        }

        return this.threads.length - 1;
    }

    step(dt) {
        const lit = this.lit();
        const flows = {
            request: Math.min(70, this.requestsRate),
            task: Math.min(70, this.room?.tasksRate ?? 0),
            change: Math.min(40, this.wiki?.rate ?? 0),
        };
        for (const [flow, rate] of Object.entries(flows)) {
            this.pending[flow] += rate * dt;
            for (; this.pending[flow] >= 1; --this.pending[flow]) {
                if ('change' === flow) {
                    this.add([[wikimedia.x, random(wikimedia.y + 20, wikimedia.y + wikimedia.h - 20)], [firehose.x + firehose.w, random(firehose.y + 30, firehose.y + firehose.h - 30)]], random(0.5, 0.8), color.change, 4);
                    continue;
                }
                if (!this.threads.length) continue;
                const [tx, ty] = threadAt(this.pickThread());
                const thread = [tx + THREADS.size / 2, ty + THREADS.size / 2];
                if ('request' === flow) {
                    const from = lit ? phoneAt(Math.floor(Math.random() * lit)) : [0, random(300, 360)];
                    const y = random(caddy.y + 50, caddy.y + caddy.h - 30);
                    this.add([from, [caddy.x, y], [caddy.x + caddy.w, y], thread], random(0.55, 0.8), color.request, 4);
                } else {
                    this.add([thread, [room.x, random(room.y + 40, room.y + 140)]], random(0.35, 0.5), color.task, 4);
                }
            }
        }

        for (const particle of this.particles) particle.t += dt / particle.duration;
        for (const particle of this.particles.filter((p) => p.t >= 1)) particle.done?.();
        this.particles = this.particles.filter((particle) => particle.t < 1);
        for (const thread of this.threads) thread.glow *= Math.exp(-dt * 3);
        this.flash = Math.max(0, this.flash - dt / 4);
    }

    draw() {
        const c = this.ctx;
        c.clearRect(0, 0, W, H);
        c.textBaseline = 'alphabetic';

        // the process, and the paths through it
        c.strokeStyle = color.line;
        c.lineWidth = 2;
        c.setLineDash([10, 8]);
        c.beginPath();
        c.roundRect(server.x, server.y, server.w, server.h, 26);
        c.stroke();
        c.setLineDash([]);
        this.text('FrankenPHP: one process', server.x + 28, server.y + 40, 22, color.muted);
        c.lineWidth = 3;
        for (const [[x1, y1], [x2, y2]] of [
            [[250, 200], [caddy.x, 200]], [[caddy.x + caddy.w, 190], [THREADS.x, 190]], [[THREADS.x + 2 * THREADS.size + THREADS.gap, 160], [room.x, 160]],
            [[room.x, room.y + 190], [hub.x + hub.w, hub.y + 60]], [[hub.x, hub.y + 60], [250, hub.y + 60]],
            [[wikimedia.x, wikimedia.y + 70], [firehose.x + firehose.w, firehose.y + 80]], [[firehose.x, firehose.y + 120], [hub.x + hub.w, hub.y + 150]],
        ]) {
            c.beginPath();
            c.moveTo(x1, y1);
            c.lineTo(x2, y2);
            c.stroke();
        }

        // the phones of the room
        const lit = this.lit();
        const teams = this.room?.teams ?? [];
        const colors = [];
        for (const team of teams) {
            for (let i = 0; i < Math.round((lit * team.phones) / Math.max(1, this.room.phones)); i++) colors.push(team.color);
        }
        for (let i = 0; i < PHONES.cols * PHONES.rows; i++) {
            const [x, y] = phoneAt(i);
            c.fillStyle = i < lit ? (colors[i] ?? color.text) : '#1a2130';
            c.beginPath();
            c.arc(x, y, 6, 0, 2 * Math.PI);
            c.fill();
        }
        this.text(`${number.format(this.room?.phones ?? 0)} phones`, PHONES.x, 44, 26);

        // Caddy and its hub
        this.card(caddy, 'Caddy', 'HTTP in');
        this.card(hub, 'Mercure hub', 'pushes out');
        const publishes = 4 * ((this.room ? 1 : 0) + (this.wiki ? 1 : 0));
        this.text(`${publishes} publishes/s`, hub.x + 18, hub.y + hub.h - 22, 20, color.push);

        // the Symfony threads: requests forget
        this.text(`Symfony: ${this.threads.length} threads`, THREADS.x, THREADS.y - 50, 24);
        this.text(`${number.format(Math.round(this.requestsRate))} requests/s`, THREADS.x, THREADS.y - 20, 22, color.request);
        this.threads.forEach((thread, i) => {
            const [x, y] = threadAt(i);
            const ready = 'ready' === thread.state;
            c.fillStyle = color.card;
            c.beginPath();
            c.roundRect(x, y, THREADS.size, THREADS.size, 14);
            c.fill();
            c.globalAlpha = ready ? thread.glow : 0;
            c.fillStyle = color.request;
            c.fill();
            c.globalAlpha = 1;
            c.strokeStyle = ready ? color.request : color.muted;
            c.setLineDash(ready ? [] : [6, 6]);
            c.lineWidth = 2;
            c.stroke();
            c.setLineDash([]);
        });
        const below = threadAt(Math.max(1, this.threads.length) - 1)[1] + THREADS.size + 40;
        this.text('requests forget', THREADS.x, below, 22, color.muted);

        // the room worker: remembers
        const runLabel = this.room ? `run ${this.room.run}` : '';
        this.card(room, 'room worker', runLabel, this.flash > 0 ? color.push : color.task);
        this.text(`${number.format(this.room?.taps ?? 0)} taps`, room.x + 18, room.y + 136, 52, color.text, 800);
        if (this.flash > 0) {
            c.globalAlpha = Math.min(1, this.flash * 2);
            this.text('new run: resumed from its last snapshot', room.x + 18, room.y + 180, 21, color.push);
            c.globalAlpha = 1;
        } else {
            this.text('remembers the race', room.x + 18, room.y + 180, 21, color.muted);
        }
        this.text(`${number.format(this.room?.tasksRate ?? 0)} tasks/s from the Symfony threads`, room.x + 18, room.y + 220, 21, color.task);

        // the firehose: remembers the last minutes of Wikipedia
        this.card(firehose, 'firehose', this.wiki ? `run ${this.wiki.run}` : '', color.change);
        this.text(`${decimal.format(this.wiki?.rate ?? 0)} changes/s`, firehose.x + 18, firehose.y + 114, 40, color.text, 800);
        this.text('remembers the last minutes of Wikipedia', firehose.x + 18, firehose.y + 150, 20, color.muted);

        // the analyzers wait for tasks
        for (let i = 0; i < ANALYZERS.count; i++) {
            const x = ANALYZERS.x + i * (ANALYZERS.size + ANALYZERS.gap);
            c.fillStyle = i < this.analyzersBusy ? color.task : color.card;
            c.beginPath();
            c.roundRect(x, ANALYZERS.y, ANALYZERS.size, ANALYZERS.size, 10);
            c.fill();
            c.strokeStyle = color.task;
            c.lineWidth = 2;
            c.stroke();
        }
        this.text('analyzers: 4 threads waiting for tasks', ANALYZERS.x + ANALYZERS.count * (ANALYZERS.size + ANALYZERS.gap) + 6, ANALYZERS.y + 36, 20, color.muted);

        // Wikimedia, outside
        this.card(wikimedia, 'Wikimedia', 'stream', color.change, 20);

        // what flows
        for (const particle of this.particles) {
            const [x, y] = this.position(particle);
            c.fillStyle = particle.fill;
            c.globalAlpha = 0.25;
            c.beginPath();
            c.arc(x, y, particle.radius * 2.2, 0, 2 * Math.PI);
            c.fill();
            c.globalAlpha = 1;
            c.beginPath();
            c.arc(x, y, particle.radius, 0, 2 * Math.PI);
            c.fill();
        }
    }

    position(particle) {
        let distance = particle.t * particle.total;
        for (let i = 0; i < particle.lengths.length; i++) {
            if (distance <= particle.lengths[i] || i === particle.lengths.length - 1) {
                const ratio = particle.lengths[i] ? Math.min(1, distance / particle.lengths[i]) : 1;
                const [x1, y1] = particle.points[i];
                const [x2, y2] = particle.points[i + 1];

                return [x1 + (x2 - x1) * ratio, y1 + (y2 - y1) * ratio];
            }
            distance -= particle.lengths[i];
        }

        return particle.points.at(-1);
    }

    card(b, title, subtitle, border = color.line, size = 26) {
        const c = this.ctx;
        c.fillStyle = color.card;
        c.strokeStyle = border;
        c.lineWidth = 2;
        c.beginPath();
        c.roundRect(b.x, b.y, b.w, b.h, 18);
        c.fill();
        c.stroke();
        this.text(title, b.x + 16, b.y + 38, size);
        if (subtitle) this.text(subtitle, b.x + 16, b.y + 66, 20, color.muted);
    }

    text(value, x, y, size, fill = color.text, weight = 600, align = 'left') {
        const c = this.ctx;
        c.font = font(size, weight);
        c.fillStyle = fill;
        c.textAlign = align;
        c.fillText(value, x, y);
    }
}
