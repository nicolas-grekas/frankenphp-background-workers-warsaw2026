// Where the taps go, on the warmup: the app as the four jobs of its server,
// animated by what the room does. Each batch of taps flies from a phone to
// the count, each update of the count goes back to every phone, and the
// changes of Wikipedia keep coming in. It names the jobs and the piece each
// one takes, never what runs them: that's the question the room leaves with.
import { decimal, number } from './live.js';

const W = 1680;
const H = 700;
const color = {
    taps: '#4cc9f0',
    count: '#ff8a3d',
    update: '#3ddc97',
    change: '#b388ff',
    line: '#232b3b',
    card: '#131824',
    text: '#e6e9ef',
    muted: '#8a93a6',
};

const server = { x: 280, y: 6, w: 1250, h: 688 };
const answer = { x: 316, y: 74, w: 480, h: 244 };
const remember = { x: 956, y: 74, w: 480, h: 244 };
const tell = { x: 316, y: 404, w: 480, h: 244 };
const watch = { x: 956, y: 404, w: 480, h: 244 };
const wikipedia = { x: 1546, y: 456, w: 134, h: 140 };
const PHONES = { x: 24, y: 70, cols: 10, rows: 28, gap: 21 };
const PAD = 22;

// the ways between them: in from the phones, back to them, and in from Wikipedia
const lanes = [
    [[250, answer.y + 146], [answer.x, answer.y + 146]],
    [[answer.x + answer.w, answer.y + 146], [remember.x, remember.y + 146]],
    [[remember.x, remember.y + 206], [tell.x + tell.w, tell.y + 40]],
    [[tell.x, tell.y + 122], [250, tell.y + 122]],
    [[wikipedia.x, wikipedia.y + 70], [watch.x + watch.w, watch.y + 122]],
    [[watch.x, watch.y + 156], [tell.x + tell.w, tell.y + 156]],
];

const font = (size, weight = 600) => `${weight} ${size}px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif`;
const random = (min, max) => min + Math.random() * (max - min);

function phoneAt(i) {
    return [PHONES.x + (i % PHONES.cols) * PHONES.gap + 5, PHONES.y + Math.floor(i / PHONES.cols) * PHONES.gap + 5];
}

export class Xray {
    constructor(canvas) {
        this.ctx = canvas.getContext('2d');
        this.particles = [];
        this.room = null;
        this.wiki = null;
        this.pending = { taps: 0, change: 0 };
        this.running = false;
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

    // each snapshot of the room is an update for every screen
    onRoom(snapshot) {
        this.room = snapshot;
        if (!this.running) return;
        this.add([[remember.x, remember.y + 206], [tell.x + tell.w, tell.y + 40]], 0.35, color.update, 5, () => this.fanOut());
    }

    onWiki(snapshot) {
        this.wiki = snapshot;
        if (this.running) this.add([[watch.x, watch.y + 156], [tell.x + tell.w, tell.y + 156]], 0.35, color.update, 4);
    }

    lit() {
        return Math.min(PHONES.cols * PHONES.rows, this.room?.phones ?? 0);
    }

    fanOut() {
        const lit = this.lit();
        const from = [tell.x, tell.y + 122];
        if (!lit) {
            this.add([from, [0, random(tell.y + 80, tell.y + 160)]], 0.45, color.update, 3);

            return;
        }
        for (let i = 0; i < Math.min(18, lit); i++) this.add([from, phoneAt(Math.floor(Math.random() * lit))], random(0.35, 0.6), color.update, 3);
    }

    add(points, duration, fill, radius, done = null) {
        if (this.particles.length > 1500) return;
        const lengths = points.slice(1).map((point, i) => Math.hypot(point[0] - points[i][0], point[1] - points[i][1]));
        this.particles.push({ points, lengths, total: lengths.reduce((a, b) => a + b, 0), t: 0, duration, fill, radius, done });
    }

    // the requests of the phones, a batch of taps or a hello each: the room
    // counts those it handles each second
    requests() {
        return this.room?.tasksRate ?? 0;
    }

    step(dt) {
        const lit = this.lit();
        const flows = {
            taps: Math.min(70, this.requests()),
            change: Math.min(40, this.wiki?.rate ?? 0),
        };
        for (const [flow, rate] of Object.entries(flows)) {
            this.pending[flow] += rate * dt;
            for (; this.pending[flow] >= 1; --this.pending[flow]) {
                if ('change' === flow) {
                    this.add([[wikipedia.x, random(wikipedia.y + 20, wikipedia.y + wikipedia.h - 20)], [watch.x + watch.w, random(watch.y + 40, watch.y + watch.h - 40)]], random(0.4, 0.6), color.change, 4);
                    continue;
                }
                // from a phone, through the answer between its lines of text, to the count
                const from = lit ? phoneAt(Math.floor(Math.random() * lit)) : [0, random(answer.y + 120, answer.y + 172)];
                const y = random(answer.y + 120, answer.y + 172);
                this.add([from, [answer.x, y], [answer.x + answer.w, y], [remember.x, random(remember.y + 120, remember.y + 172)]], random(0.7, 1), color.taps, 4);
            }
        }

        for (const particle of this.particles) particle.t += dt / particle.duration;
        for (const particle of this.particles.filter((p) => p.t >= 1)) particle.done?.();
        this.particles = this.particles.filter((particle) => particle.t < 1);
    }

    draw() {
        const c = this.ctx;
        c.clearRect(0, 0, W, H);
        c.textBaseline = 'alphabetic';

        // the server, and the ways through it
        c.strokeStyle = color.line;
        c.lineWidth = 2;
        c.setLineDash([10, 8]);
        c.beginPath();
        c.roundRect(server.x, server.y, server.w, server.h, 26);
        c.stroke();
        c.setLineDash([]);
        this.text('One server', server.x + 36, server.y + 46, 28, color.muted);
        c.lineWidth = 3;
        for (const [[x1, y1], [x2, y2]] of lanes) {
            c.beginPath();
            c.moveTo(x1, y1);
            c.lineTo(x2, y2);
            c.stroke();
        }

        // the phones of the room
        const lit = this.lit();
        for (let i = 0; i < PHONES.cols * PHONES.rows; i++) {
            const [x, y] = phoneAt(i);
            c.fillStyle = i < lit ? color.text : '#1a2130';
            c.beginPath();
            c.arc(x, y, 6, 0, 2 * Math.PI);
            c.fill();
        }
        this.text(`${number.format(this.room?.phones ?? 0)} phones`, PHONES.x, 46, 28);

        // the four jobs: what the server does, the piece it takes, how much of it right now
        this.job(answer, color.taps, 'Answer every phone', 'a web server', `${number.format(this.requests())} requests a second`);
        this.job(remember, color.count, 'Remember the count', 'a memory all requests share');
        this.text(`${number.format(this.room?.taps ?? 0)} taps`, remember.x + PAD, remember.y + remember.h - 30, 64, color.text, 800, remember.w - 2 * PAD);
        this.job(tell, color.update, 'Tell every screen', 'a push channel, always open', '4 times a second');
        this.job(watch, color.change, 'Watch Wikipedia', 'a process that never stops', `${decimal.format(this.wiki?.rate ?? 0)} changes a second`);

        // Wikipedia, outside
        this.frame(wikipedia, color.change);
        this.text('Wikipedia', wikipedia.x + 14, wikipedia.y + 44, 22, color.text, 600, wikipedia.w - 28);
        this.text('live', wikipedia.x + 14, wikipedia.y + 72, 20, color.muted, 400);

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

    job(box, tint, title, piece, now = '') {
        const width = box.w - 2 * PAD;
        this.frame(box, tint);
        this.text(title, box.x + PAD, box.y + 58, 40, color.text, 700, width);
        this.text(piece, box.x + PAD, box.y + 98, 28, color.muted, 400, width);
        if (now) this.text(now, box.x + PAD, box.y + box.h - 32, 32, tint, 600, width);
    }

    frame(box, border) {
        const c = this.ctx;
        c.fillStyle = color.card;
        c.strokeStyle = border;
        c.lineWidth = 2;
        c.beginPath();
        c.roundRect(box.x, box.y, box.w, box.h, 18);
        c.fill();
        c.stroke();
    }

    // never wider than its box: past maxWidth, the canvas squeezes the text
    text(value, x, y, size, fill = color.text, weight = 600, maxWidth = 0) {
        const c = this.ctx;
        c.font = font(size, weight);
        c.fillStyle = fill;
        c.textAlign = 'left';
        maxWidth ? c.fillText(value, x, y, maxWidth) : c.fillText(value, x, y);
    }
}
