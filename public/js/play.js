// The phone side of the room: the race and the lights. The taps of a race are
// counted here, and their total sent as often as the room asks: the requests
// stay about the same whatever the number of phones, and a total sent twice,
// or lost, changes nothing. Outside a race, nothing is sent: the room comes
// from the hub, once a second, which also tells the server how many phones
// follow it, and the phone moves its clocks itself in between. A room full of
// phones does everything at once, so whatever can wait waits a random moment:
// a send, a send that failed, a reconnection to the hub.
import { clock, resultLine, words } from './wiki-time.js';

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

const random = (min, max) => min + Math.random() * (max - min);

let room = JSON.parse(root.dataset.room);
let offset = room.now - Date.now() / 1000; // the clock of the server minus this one, in seconds
let receivedAt = Date.now();
// the taps of this phone in the race, and of them those the room counted, kept across reloads of the page
const thisRace = storage.race === String(room.startsAt);
let total = thisRace ? Number(storage.total) || 0 : 0;
let counted = thisRace ? Number(storage.counted) || 0 : 0;
let sending = false;
// the first send of a race comes at a random moment of its first interval
const firstSend = (snapshot) => (snapshot.startsAt - offset) * 1000 + random(250, 1000 * (snapshot.sendEvery || 0.5));
let sendAt = firstSend(room);
// after a failed send, the next one waits up to 30 seconds, longer each time
let failures = 0;
let retryAt = 0;

const serverNow = () => Date.now() / 1000 + offset;
const all = (name) => root.querySelectorAll(`[data-play="${name}"]`);
const set = (name, text) => all(name).forEach((element) => (element.textContent = text));

function screen() {
    if ('lights' === room.phase) return 'lights';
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

    set('phones', number.format(room.phones));
    set('phones-word', 1 === room.phones ? 'phone' : 'phones');
    set('countdown', Math.max(1, Math.ceil(room.startsAt - serverNow())));
    set('left', Math.max(0, Math.ceil(room.endsAt - serverNow())));
    set('mine', number.format(total));
    all('mine-line').forEach((element) => (element.hidden = !total));
    set('wiki-time', clock(wikiSeconds()));
    set('wiki-words', words(room.wikiSeconds));
    set('race-seconds', Math.round(room.endsAt - room.startsAt));
    set('result-line', resultLine(room));
}

// between two pushes, a second apart, the Wikipedia time of the room runs at
// its pace of the last second, and never goes back during a race
let shown = { race: null, seconds: 0 };
function wikiSeconds() {
    if ('race' !== screen()) return room.wikiSeconds;
    if (shown.race !== room.startsAt) shown = { race: room.startsAt, seconds: 0 };
    const ahead = (Math.min(1.5, (Date.now() - receivedAt) / 1000) * (room.rate ?? 0)) / room.wikiRate;

    return (shown.seconds = Math.max(shown.seconds, room.wikiSeconds + ahead));
}

function update(snapshot) {
    offset = snapshot.now - Date.now() / 1000;
    receivedAt = Date.now();
    // a new race starts from zero
    if (snapshot.startsAt !== room.startsAt) {
        total = counted = 0;
        sendAt = firstSend(snapshot);
    }
    room = snapshot;
    if ('lights' === room.phase) light(room.lights);
    draw();
}

// lights up now and then, with the changes of the last second: a gentle fade,
// never more than once in 2 seconds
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
    if (sending || total <= counted || Date.now() < Math.max(sendAt, retryAt)) return;
    // the totals of a race count until a few seconds past its end
    if ('race' !== room.phase || serverNow() < room.startsAt || serverNow() >= room.closesAt) return;

    sending = true;
    try {
        const response = await fetch(root.dataset.taps, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ phone: storage.phone, race: room.startsAt, total }),
            signal: AbortSignal.timeout?.(10000),
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const answer = await response.json();
        counted = Math.max(counted, answer.counted);
        storage.counted = String(counted);
        sendAt = Date.now() + 1000 * (answer.next || room.sendEvery || 0.5) * random(0.75, 1.25);
        failures = 0;
    } catch {
        // the server is busy or restarts, or the network hiccups: sent again later
        retryAt = Date.now() + random(0.5, 1) * Math.min(30000, 1000 * 2 ** failures++);
    } finally {
        sending = false;
    }
    draw();
}

let awake = null;
async function stayAwake() {
    if (awake && !awake.released) return;
    try {
        awake = await navigator.wakeLock?.request('screen');
    } catch {
        // the screen may dim, the race still counts
    }
}

root.addEventListener('pointerdown', (event) => {
    stayAwake();
    const button = event.target.closest('[data-action="tap"]');
    if (!button || 'race' !== screen()) return;
    event.preventDefault();
    if (storage.race !== String(room.startsAt)) {
        storage.race = String(room.startsAt);
        storage.counted = '0';
    }
    storage.total = String(++total);
    navigator.vibrate?.(8);
    button.classList.add('hit');
    setTimeout(() => button.classList.remove('hit'), 60);
    draw();
});

// what the styles can't stop on every browser: a selection that starts from a
// missed tap, the menu of a long press
for (const type of ['selectstart', 'contextmenu']) document.addEventListener(type, (event) => event.preventDefault());

document.addEventListener('visibilitychange', () => 'visible' === document.visibilityState && stayAwake());

// the hub pushes the room once a second. After a network error, the
// browser reconnects by itself; after an error status, like that of a server
// restarting, it gives up, and the page reconnects 5 to 20 seconds later
let pushedAt = Date.now();
function follow() {
    const source = new EventSource(root.dataset.hub);
    source.addEventListener('room', (event) => {
        pushedAt = Date.now();
        update(JSON.parse(event.data));
    });
    source.onerror = () => EventSource.CLOSED === source.readyState && setTimeout(follow, random(5000, 20000));
}
follow();

// without a push for 10 seconds, the room from /room.json, every 10 to 20
async function poll() {
    if (Date.now() - pushedAt > 10000) {
        try {
            update(await (await fetch(root.dataset.fallback)).json());
        } catch {
            // the next time
        }
    }
    setTimeout(poll, random(10000, 20000));
}
setTimeout(poll, random(10000, 20000));

stayAwake();
setInterval(flush, 250);
setInterval(draw, 200);
draw();
