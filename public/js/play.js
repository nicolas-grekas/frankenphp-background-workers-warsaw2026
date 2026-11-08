// The phone side of the room: the poll, the race, the lights. Taps are counted
// here and sent four times a second, a hello every 5 seconds otherwise; the
// room comes from the hub.
const root = document.getElementById('play');
const number = new Intl.NumberFormat('en');

const storage = (() => {
    try {
        localStorage.setItem('probe', '1');

        return localStorage;
    } catch {
        return {};
    }
})();
storage.phone ||= globalThis.crypto?.randomUUID?.() ?? `${Math.random().toString(36).slice(2)}${Date.now().toString(36)}`;

let room = JSON.parse(root.dataset.room);
let offset = room.now - Date.now() / 1000; // the clock of the server minus this one, in seconds
let team = storage.team === undefined || storage.team === null ? null : +storage.team;
let pending = 0; // taps not sent yet
let counted = 0; // taps the room counted
let score = 0;
let sending = false;
let lastSent = 0;

const serverNow = () => Date.now() / 1000 + offset;
const all = (name) => root.querySelectorAll(`[data-play="${name}"]`);
const set = (name, text) => all(name).forEach((element) => (element.textContent = text));

function screen() {
    if ('poll' === room.phase || 'lights' === room.phase) return room.phase;
    if (null === team || !room.teams[team]) return 'teams';
    if ('race' === room.phase) {
        if (serverNow() < room.startsAt) return 'countdown';
        if (serverNow() < room.endsAt) return 'race';

        return 'over';
    }

    return 'over' === room.phase ? 'over' : 'lobby';
}

function draw() {
    const current = screen();
    for (const section of root.querySelectorAll('[data-screen]')) section.hidden = section.dataset.screen !== current;
    root.classList.toggle('lights', 'lights' === current);
    set('title', 'poll' === current ? 'Quick question' : 'Out-edit Wikipedia');
    all('footer').forEach((element) => (element.hidden = !['race', 'over'].includes(current)));

    set('phones', number.format(room.phones));
    set('phones-word', 1 === room.phones ? 'phone' : 'phones');
    if (null !== team && room.teams[team]) {
        root.style.setProperty('--team', room.teams[team].color);
        set('team', room.teams[team].name);
        score = Math.max(score, room.teams[team].score);
    }
    set('countdown', Math.max(1, Math.ceil(room.startsAt - serverNow())));
    set('left', Math.max(0, Math.ceil(room.endsAt - serverNow())));
    set('mine', number.format(counted + pending));
    set('score', number.format(score));
    set('points', room.points);
    all('rules').forEach((element) => (element.hidden = room.points <= 1));

    const ranking = room.teams.map((t, i) => ({ ...t, i })).sort((a, b) => b.score - a.score);
    const tie = ranking.length > 1 && ranking[0].score === ranking[1].score;
    set('winner', tie ? "It's a tie!" : `${ranking[0].name} wins!`);
    for (const podium of all('podium')) {
        podium.replaceChildren(...ranking.map((t) => {
            const item = document.createElement('li');
            item.style.setProperty('--team', t.color);
            item.append(t.name, Object.assign(document.createElement('strong'), { textContent: number.format(t.score) }));

            return item;
        }));
    }
}

function update(snapshot) {
    offset = snapshot.now - Date.now() / 1000;
    // a new race starts from zero
    if (snapshot.startsAt !== room.startsAt) {
        counted = pending = score = 0;
    }
    room = snapshot;
    if ('lights' === room.phase) light(room.lights);
    draw();
}

// lights up now and then, with the changes of the last quarter of a second:
// a gentle fade, never more than once in 2 seconds
let lit = 0;
function light({ humans, bots }) {
    const changes = humans + bots;
    if (!changes || Date.now() - lit < 2000 || Math.random() > Math.min(0.5, changes * 0.004)) return;
    lit = Date.now();
    for (const element of all('light')) {
        element.style.setProperty('--light', Math.random() * changes < humans ? '#4cc9f0' : '#b388ff');
        element.classList.remove('on');
        void element.offsetWidth;
        element.classList.add('on');
    }
}

async function flush() {
    if (sending || null === team) return;
    if (!pending && Date.now() - lastSent < 5000) return;

    const taps = Math.min(pending, 20);
    pending -= taps;
    sending = true;
    lastSent = Date.now();
    try {
        const response = await fetch(root.dataset.taps, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ phone: storage.phone, team, taps }),
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const result = await response.json();
        counted += result.counted;
        score = Math.max(score, result.score);
    } catch {
        // the room worker restarts, or the network hiccups: sent again next time
        pending += taps;
    } finally {
        sending = false;
    }
    draw();
}

async function stayAwake() {
    try {
        await navigator.wakeLock?.request('screen');
    } catch {
        // the screen may dim, the race still counts
    }
}

root.addEventListener('pointerdown', (event) => {
    if (!event.target.closest('[data-action="tap"]') || 'race' !== screen()) return;
    event.preventDefault();
    ++pending;
    navigator.vibrate?.(8);
    const button = event.target.closest('[data-action="tap"]');
    button.classList.add('hit');
    setTimeout(() => button.classList.remove('hit'), 60);
    draw();
});

root.addEventListener('submit', async (event) => {
    event.preventDefault();
    stayAwake();
    const choices = [...event.target.querySelectorAll('input:checked')].map((input) => +input.value);
    try {
        const response = await fetch(root.dataset.vote, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ phone: storage.phone, choices }),
        });
        all('thanks').forEach((element) => (element.hidden = !response.ok));
    } catch {
        // the button is still there
    }
});

root.addEventListener('click', (event) => {
    const choice = event.target.closest('[data-team]');
    if (choice) {
        team = storage.team = +choice.dataset.team;
        lastSent = 0;
        stayAwake();
        flush();
    }
    if (event.target.closest('[data-action="change-team"]')) {
        team = null;
        delete storage.team;
    }
    draw();
});

document.addEventListener('visibilitychange', () => 'visible' === document.visibilityState && null !== team && stayAwake());

// the hub pushes the room four times a second, /room.json when out of reach
const source = new EventSource(root.dataset.hub);
let failures = 0;
source.addEventListener('room', (event) => {
    failures = 0;
    update(JSON.parse(event.data));
});
source.onerror = () => {
    if (++failures < 5) return;
    source.close();
    setInterval(async () => {
        try {
            update(await (await fetch(root.dataset.fallback)).json());
        } catch {
            // next second
        }
    }, 1000);
};

setInterval(flush, 250);
setInterval(draw, 200);
draw();
